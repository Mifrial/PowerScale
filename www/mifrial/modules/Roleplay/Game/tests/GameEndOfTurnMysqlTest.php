<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Messages\Chat\Dto\MessageRecord;
use Mifrial\Messages\Chat\Interface\Container\IChatContainer;
use Mifrial\Messages\Chat\Interface\Service\IChats;
use Mifrial\Roleplay\Character\Dto\NewCharacter;
use Mifrial\Roleplay\Character\Interface\Container\ICharacterContainer;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterActualMutations;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheetEngines;
use Mifrial\Roleplay\Game\Dto\GameActiveEffectNew;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use Mifrial\Roleplay\Game\Interface\Service\IGameProcesses;
use Mifrial\Roleplay\Game\Repository\GameActiveEffectRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameProcessRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;
use Mifrial\Roleplay\Game\Service\GameCombatThread;
use Mifrial\Roleplay\Game\Service\GamePermissionKeys;
use Mifrial\Roleplay\Game\Service\GameStrikeSheetWrites;
use Mifrial\Roleplay\Game\Table\GameBattleTable;
use Mifrial\Roleplay\Mechanic\Exception\MechanicInvalidException;
use Mifrial\Roleplay\Mechanic\Interface\Container\IMechanicContainer;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanics;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceRecord;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Game 32 MySQL: конец хода, кровь, DOT, долг и курсор.
 */
final class GameEndOfTurnMysqlTest extends TestCase
{
    use GameMysqlFixture;

    private ?IRequestContext $requestContext = null;

    private ?int $worldRevision = null;

    /**
     * MySQL или skip.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->connectGameMysql();
        $requestContext = $this->gameApplication()->getLocator()->get(IKernelContainer::class)->get(IRequestContext::class);
        self::assertInstanceOf(IRequestContext::class, $requestContext);
        $this->requestContext = $requestContext;
    }

    /**
     * endTurn вне боя отказывает, лист не меняется.
     *
     * @return void
     */
    public function testEndTurnOutsideBattleLeavesSheet(): void
    {
        $world = $this->world();
        $gameId = $this->addGame($world->getId());
        $hero = $this->admit($world->getId(), $gameId, 'Hero');
        $before = $this->characterFacade()->get($hero)->getActualVersion();
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $refused = $this->endTurn($gameId, 1, 'outside', 1, $before);
        self::assertSame('GAME_INVALID', $refused['error']['code'] ?? null, json_encode($refused));
        self::assertSame($before, $this->characterFacade()->get($hero)->getActualVersion());
        self::assertSame([], $this->states($hero));
    }

    /**
     * Open 1→1 блокирует конец хода. Долг remaining>0 не блокирует.
     *
     * @return void
     */
    public function testOpenStrikeBlocksEndTurnButDebtDoesNot(): void
    {
        $opened = $this->battlePair();
        $declared = $this->declare($opened, 'open-hit', $this->strike($opened['hero'], $opened['ally'], 'swing'));
        self::assertTrue($declared['success'], json_encode($declared));
        self::assertArrayNotHasKey('debt', $declared['data']);
        $sheet = $this->characterFacade()->get($opened['hero'])->getActualVersion();
        $blocked = $this->endTurn($opened['gameId'], $opened['battleId'], 'blocked', $declared['data']['version'], $sheet);
        self::assertSame('GAME_INVALID', $blocked['error']['code'] ?? null, json_encode($blocked));
        self::assertSame(0, $this->battleRow($opened['battleId'])['active_index']);
        self::assertSame($sheet, $this->characterFacade()->get($opened['hero'])->getActualVersion());

        $debt = $this->battlePair();
        $strikesBefore = $this->countActions('strike');
        $held = $this->declare($debt, 'debt-hit', $this->strike($debt['hero'], $debt['ally'], 'heavy'));
        self::assertTrue($held['success'], json_encode($held));
        self::assertTrue($held['data']['debt']);
        self::assertSame($strikesBefore, $this->countActions('strike'));
        $passed = $this->endTurn(
            $debt['gameId'],
            $debt['battleId'],
            'debt-pass',
            $held['data']['version'],
            $this->characterFacade()->get($debt['hero'])->getActualVersion(),
        );
        self::assertTrue($passed['success'], json_encode($passed));
        self::assertSame(1, $passed['data']['activeIndex']);
        self::assertArrayHasKey('character:' . $debt['hero'], $this->battleRow($debt['battleId'])['action_debt']);
    }

    /**
     * Конец хода атакующего снимает его метки, чужие остаются.
     *
     * @return void
     */
    public function testEndTurnExpiresAttackerMarks(): void
    {
        $scene = $this->battlePair();
        $row = $this->battleRow($scene['battleId']);
        $order = is_array($row['turn_order'] ?? null) ? $row['turn_order'] : [];
        $current = $order[$row['active_index'] ?? 0] ?? null;
        self::assertIsArray($current);
        $other = null;
        foreach ($order as $entry) {
            if (
                is_array($entry)
                && ($entry['type'] !== $current['type'] || $entry['id'] !== $current['id'])
            ) {
                $other = $entry;
            }
        }
        self::assertIsArray($other);

        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $gateway->open(GameBattleTable::class)->records()->update($scene['battleId'], [
            'marks' => [
                $this->battleMark($current['id'], $current),
                $this->battleMark($other['id'], $current, $other),
            ],
        ]);

        $ended = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'mark-expire',
            $row['state_version'],
            $this->characterFacade()->get($current['id'])->getActualVersion(),
        );
        self::assertTrue($ended['success'], json_encode($ended));

        $marks = $this->battleRow($scene['battleId'])['marks'] ?? [];
        self::assertCount(1, $marks);
        self::assertSame($other['id'], $marks[0]['expires']['of']['id'] ?? null);
    }

    /**
     * Конец хода прогоняет Ожидание: снимок сгорает, подготовка остаётся.
     *
     * @return void
     */
    public function testEndTurnRunsWaitAndKeepsPreparedDefense(): void
    {
        $scene = $this->battlePair();
        $key = 'character:' . $scene['hero'];
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $targetKey = 'character:' . $scene['ally'];
        $gateway->open(GameBattleTable::class)->records()->update($scene['battleId'], [
            'pending_action_effects' => [$key => [
                [
                    'sourceRuleCode' => 'old-strike',
                    'effect' => [
                        'type' => 'last_strike_snapshot',
                        'kind' => 'other',
                        'hits' => [[
                            'targetKey' => $targetKey,
                            'attackSr' => 1,
                            'reaction' => 'ignore',
                            'damaged' => false,
                        ]],
                    ],
                ],
                [
                    'sourceRuleCode' => 'counter',
                    'effect' => [
                        'type' => 'prepared_defense_counter',
                        'targetKey' => $targetKey,
                        'reaction' => 'ignore',
                    ],
                ],
            ]],
        ]);
        $battle = $this->battleRow($scene['battleId']);
        $ended = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'wait-only',
            $battle['state_version'],
            $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        );
        self::assertTrue($ended['success'], json_encode($ended));
        self::assertArrayHasKey('pendingActionEffects', $ended['data']);
        $after = $this->battleRow($scene['battleId'])['pending_action_effects'][$key] ?? [];
        $types = $this->waitEffectTypes($after);
        self::assertContains('prepared_defense_counter', $types);
        self::assertNotContains('last_strike_snapshot', $types);

        $messages = $this->chatMessagesOfKind($scene['gameId'], 'turn');
        $actionMessages = array_values(array_filter(
            $messages,
            static fn (MessageRecord $message): bool => str_contains($message->getContent(), 'совершает действие'),
        ));
        self::assertCount(1, $actionMessages);
        self::assertSame(
            'b' . $scene['battleId'] . '-r1-t0',
            $this->threadOf($actionMessages[0])['id'] ?? null,
        );
        $speakers = $this->attachmentsOfType([$actionMessages[0]], 'chat_speaker');
        self::assertIsArray($speakers[0] ?? null);
        self::assertSame('character', $speakers[0]['kind'] ?? null);
        self::assertNotEmpty($messages);
        $last = $messages[array_key_last($messages)];
        self::assertStringContainsString('Ходит', $last->getContent());
        self::assertSame(
            'b' . $scene['battleId'] . '-r1-t1',
            $this->threadOf($last)['id'] ?? null,
        );
    }

    /**
     * При 0 ОД Ожидание не исполняется: ход передаётся без карточки.
     *
     * @return void
     */
    public function testEndTurnWithoutActionPointsSkipsWait(): void
    {
        $scene = $this->battlePair([], 0);
        self::assertSame(0, $this->apOf($scene['hero']));
        $battle = $this->battleRow($scene['battleId']);
        $ended = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'wait-zero',
            $battle['state_version'],
            $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        );
        self::assertTrue($ended['success'], json_encode($ended));
        self::assertSame(1, $ended['data']['activeIndex']);
        $messages = $this->chatMessagesOfKind($scene['gameId'], 'turn');
        $wait = array_values(array_filter(
            $messages,
            static fn (MessageRecord $message): bool => str_contains($message->getContent(), '[[rule:wait]]'),
        ));
        self::assertCount(0, $wait);
        $last = $messages[array_key_last($messages)];
        self::assertStringContainsString('Ходит', $last->getContent());
    }

    /**
     * Передача хода не закрывает открытый процесс.
     *
     * @return void
     */
    public function testEndTurnKeepsOpenProcess(): void
    {
        $scene = $this->battlePair();
        $processes = $this->gameApplication()->getLocator()->get(IGameContainer::class)->get(IGameProcesses::class);
        self::assertInstanceOf(IGameProcesses::class, $processes);
        $opened = $processes->open($scene['gameId'], $scene['battleId'], 'character', $scene['hero']);
        self::assertSame('open', $opened['status']);
        $battle = $this->battleRow($scene['battleId']);
        $ended = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'wait-keeps-process',
            $battle['state_version'],
            $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        );
        self::assertTrue($ended['success'], json_encode($ended));
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $row = (new GameProcessRepository($gateway))->findOpenForActor(
            $scene['battleId'],
            'character',
            $scene['hero'],
        );
        self::assertNotNull($row);
        self::assertSame($opened['processId'], $row->getId());
    }

    /**
     * Тик свёртывания пишет clotting, зажим держит закрытость, кровь — сумма остатков.
     *
     * @return void
     */
    public function testClottingTickHeldClosureAndBloodTotal(): void
    {
        $scene = $this->battlePair();
        $version = $this->mutate($scene['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'gash',
            'value' => 4,
            'parameters' => [
                'bandage' => 0,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ], [
            'kind' => 'putState',
            'stateRuleCode' => 'nick',
            'value' => 2,
            'parameters' => [
                'bandage' => 0,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ], [
            'kind' => 'putState',
            'stateRuleCode' => 'pinch',
            'value' => 3,
            'parameters' => [
                'bandage' => 0,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => ['kind' => 'character', 'id' => $scene['ally']],
            ],
        ]]);
        $ended = $this->endTurn($scene['gameId'], $scene['battleId'], 'clot', 2, $version);
        self::assertTrue($ended['success'], json_encode($ended));

        $chatId = $this->gameFacade()->get($scene['gameId'])->getGameChatId();
        self::assertIsInt($chatId);
        $chats = $this->gameApplication()->getLocator()->get(IChatContainer::class)->get(IChats::class);
        self::assertInstanceOf(IChats::class, $chats);
        $clottingRolls = [];
        $clottingMessages = [];
        foreach ($chats->findMessagePage($chatId, $this->ownerUserId, 100, 0)->getItems() as $message) {
            if (!str_contains($message->getContent(), 'Clot')) {
                continue;
            }

            $clottingMessages[] = $message;
            foreach ($this->attachmentsOfType([$message], 'roll') as $payload) {
                $clottingRolls[] = $payload;
            }
        }

        self::assertNotEmpty($clottingRolls);
        foreach ($clottingRolls as $payload) {
            self::assertIsArray($payload);
            self::assertArrayHasKey('roll', $payload);
            self::assertArrayHasKey('success', $payload);
            self::assertArrayHasKey('label', $payload);
            self::assertArrayHasKey('faces', $payload);
        }

        $expectedThread = GameCombatThread::buildTurn($scene['battleId'], 1, 0);
        self::assertNotEmpty($clottingMessages);
        foreach ($clottingMessages as $message) {
            $thread = $this->threadOf($message);
            self::assertSame($expectedThread['id'], $thread['id'] ?? null);
            self::assertSame($expectedThread['parentId'], $thread['parentId'] ?? null);
            self::assertSame($expectedThread['kind'], $thread['kind'] ?? null);
        }

        $rows = $this->rowsByCode($scene['hero']);
        self::assertGreaterThan(0, $rows['gash']['parameters']['clotting']);
        self::assertLessThanOrEqual(4, $rows['gash']['parameters']['clotting']);
        self::assertSame(2, $rows['nick']['value']);
        self::assertSame(3, $rows['pinch']['value']);

        $expected = 0;
        foreach (['gash' => false, 'nick' => false, 'pinch' => true] as $code => $held) {
            $row = $rows[$code];
            $value = $row['value'];
            $clotting = $row['parameters']['clotting'];
            $closure = min($value, $row['parameters']['bandage'] + $clotting);
            if ($held) {
                $closure = max($closure, 1);
            }

            $expected += max(0, $value - $closure);
        }

        self::assertSame($expected, $rows['blood']['value']);
    }

    /**
     * Кровь копится в isBloodLoss. Прирост крови даёт floor(Δ/10) истощения. Воля при Δ.
     * Увечье только если ход увеличил кровь и итог ≥ 40.
     *
     * @return void
     */
    public function testBloodFloorWillAndMaimOnlyWhenRaisedPastForty(): void
    {
        $small = $this->battlePair();
        $smallVersion = $this->mutate($small['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'nick',
            'value' => 13,
            'parameters' => [
                'bandage' => 0,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ]]);
        $smallEnd = $this->endTurn($small['gameId'], $small['battleId'], 'bleed-small', 2, $smallVersion);
        self::assertTrue($smallEnd['success'], json_encode($smallEnd));
        $smallRows = $this->rowsByCode($small['hero']);
        self::assertSame(12, $smallRows['blood']['value']);
        self::assertSame(1, $this->stateTotal($small['hero'], 'tired'));
        self::assertArrayHasKey('weak', $smallRows);
        self::assertArrayNotHasKey('maim', $smallRows);
        $increaseMessages = array_values(array_filter(
            $this->chatMessagesOfKind($small['gameId'], 'turn'),
            static fn (MessageRecord $message): bool => str_starts_with($message->getContent(), 'Blood: +')
                || str_starts_with($message->getContent(), 'Tired: +'),
        ));
        self::assertNotEmpty($increaseMessages);
        $smallThread = GameCombatThread::buildTurn($small['battleId'], 1, 0);
        foreach ($increaseMessages as $message) {
            $thread = $this->threadOf($message);
            self::assertSame($smallThread['id'], $thread['id'] ?? null);
            self::assertSame($smallThread['parentId'], $thread['parentId'] ?? null);
            self::assertSame($smallThread['kind'], $thread['kind'] ?? null);
        }

        $past = $this->battlePair();
        $pastVersion = $this->mutate($past['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'blood',
            'value' => 49,
        ], [
            'kind' => 'putState',
            'stateRuleCode' => 'nick',
            'value' => 2,
            'parameters' => [
                'bandage' => 0,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ]]);
        $pastEnd = $this->endTurn($past['gameId'], $past['battleId'], 'bleed-40', 2, $pastVersion);
        self::assertTrue($pastEnd['success'], json_encode($pastEnd));
        $pastRows = $this->rowsByCode($past['hero']);
        self::assertSame(50, $pastRows['blood']['value']);
        // Кровь 50 даёт floor(50/10)=5 производного истощения.
        self::assertSame(5, $this->stateTotal($past['hero'], 'tired'));
        self::assertArrayHasKey('maim', $pastRows);

        $quiet = $this->battlePair();
        $quietVersion = $this->mutate($quiet['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'blood',
            'value' => 45,
        ], [
            'kind' => 'putState',
            'stateRuleCode' => 'nick',
            'value' => 2,
            'parameters' => [
                'bandage' => 2,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ]]);
        $quietEnd = $this->endTurn($quiet['gameId'], $quiet['battleId'], 'bleed-zero', 2, $quietVersion);
        self::assertTrue($quietEnd['success'], json_encode($quietEnd));
        $quietRows = $this->rowsByCode($quiet['hero']);
        self::assertSame(45, $quietRows['blood']['value']);
        self::assertArrayNotHasKey('maim', $quietRows);
    }

    /**
     * Кровь упирается в потолок, а на переходе через него бросает последнее увечье.
     *
     * @return void
     */
    public function testBloodCapGivesFinalInjuryAtCapDifficulty(): void
    {
        $scene = $this->battlePair();
        $version = $this->mutate($scene['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'blood',
            'value' => 99,
        ], [
            'kind' => 'putState',
            'stateRuleCode' => 'nick',
            'value' => 2,
            'parameters' => [
                'bandage' => 0,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ]]);
        $ended = $this->endTurn($scene['gameId'], $scene['battleId'], 'bleed-cap', 2, $version);
        self::assertTrue($ended['success'], json_encode($ended));

        $rows = $this->rowsByCode($scene['hero']);
        self::assertSame(100, $rows['blood']['value']);
        self::assertArrayHasKey('maim', $rows);

        $rolls = $this->attachmentsOfType(
            $this->chatMessagesOfKind($scene['gameId'], 'turn'),
            'roll',
        );
        $maimRoll = null;
        foreach ($rolls as $payload) {
            if (is_array($payload) && ($payload['label'] ?? null) === 'Maim') {
                $maimRoll = $payload;
            }
        }

        self::assertIsArray($maimRoll);
        self::assertSame(['base' => 64, 'size' => 0], $maimRoll['difficulty'] ?? null);

        // Кровь уже на потолке: следующий ход героя не увеличивает её и не бросает новое увечье.
        $allyTurn = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'bleed-cap-ally',
            $ended['data']['version'],
            $this->characterFacade()->get($scene['ally'])->getActualVersion(),
        );
        self::assertTrue($allyTurn['success'], json_encode($allyTurn));
        $heroTurn = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'bleed-cap-hero',
            $allyTurn['data']['version'],
            $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        );
        self::assertTrue($heroTurn['success'], json_encode($heroTurn));
        self::assertSame(100, $this->rowsByCode($scene['hero'])['blood']['value']);

        $maimRolls = 0;
        foreach ($this->attachmentsOfType($this->chatMessagesOfKind($scene['gameId'], 'turn'), 'roll') as $payload) {
            if (is_array($payload) && ($payload['label'] ?? null) === 'Maim') {
                $maimRolls++;
            }
        }
        self::assertSame(1, $maimRolls);
    }

    /**
     * Летальное увечье в конце хода: одна проверка смерти, без refill и с озвучкой.
     *
     * @return void
     */
    public function testEndTurnDeathRollsOnceSkipsRefillAndSpeaks(): void
    {
        $scene = $this->battlePair([], 4, true);
        $this->mutate($scene['hero'], [
            ['kind' => 'setResourceCurrent', 'resourceCode' => 'ap', 'current' => 1],
        ]);
        $version = $this->mutate($scene['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'maim',
            'value' => 20,
            'maim' => [
                'permanent' => false,
                'lethal' => true,
                'disfiguring' => false,
                'healTotal' => 1,
                'healUnit' => 'days',
            ],
        ]]);

        $ended = $this->endTurn($scene['gameId'], $scene['battleId'], 'death-hero', 2, $version);
        self::assertTrue($ended['success'], json_encode($ended));
        self::assertArrayHasKey('dead', $this->rowsByCode($scene['hero']));
        self::assertSame(0, $this->apOf($scene['hero']));

        $messages = $this->chatMessagesOfKind($scene['gameId'], 'turn');
        self::assertSame(1, $this->countDeathRolls($messages));
        $contents = array_map(
            static fn (MessageRecord $message): string => $message->getContent(),
            $messages,
        );
        self::assertContains('Проверка на смерть: смерть.', $contents);
        self::assertContains('Hero погибает от смертельного увечья.', $contents);

        $allyTurn = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'death-ally',
            $ended['data']['version'],
            $this->characterFacade()->get($scene['ally'])->getActualVersion(),
        );
        self::assertTrue($allyTurn['success'], json_encode($allyTurn));
        $heroTurn = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'death-hero-dead',
            $allyTurn['data']['version'],
            $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        );
        self::assertTrue($heroTurn['success'], json_encode($heroTurn));
        self::assertSame(0, $this->apOf($scene['hero']));
        self::assertSame(
            1,
            $this->countDeathRolls($this->chatMessagesOfKind($scene['gameId'], 'turn')),
        );
    }

    /**
     * Число бросков проверки на смерть в сообщениях.
     *
     * @param list<MessageRecord> $messages Сообщения.
     *
     * @return int Число бросков.
     */
    private function countDeathRolls(array $messages): int
    {
        $count = 0;
        foreach ($this->attachmentsOfType($messages, 'roll') as $payload) {
            if (is_array($payload) && ($payload['label'] ?? null) === 'Проверка на смерть') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * DOT стреляет, сила ≤ 0 снимает строку, sidecar раны не стреляет.
     *
     * @return void
     */
    public function testDotFiresAndRemovesSpentRow(): void
    {
        $scene = $this->battlePair();
        $version = $this->mutate($scene['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'burn',
            'value' => 4,
        ], [
            'kind' => 'putState',
            'stateRuleCode' => 'gash',
            'value' => 5,
            'parameters' => [
                'bandage' => 5,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ]]);
        $ended = $this->endTurn($scene['gameId'], $scene['battleId'], 'dot', 2, $version);
        self::assertTrue($ended['success'], json_encode($ended));
        $rows = $this->rowsByCode($scene['hero']);
        self::assertSame(5, $rows['gash']['value']);
        self::assertArrayNotHasKey('hurt', $rows);
        self::assertGreaterThan(0, $rows['tired']['value']);

        $dotMessages = $this->chatMessagesOfKind($scene['gameId'], 'dot');
        self::assertNotEmpty($dotMessages);
        $dotCalc = $this->attachmentsOfType($dotMessages, 'dot-tick');
        self::assertIsArray($dotCalc[0] ?? null);
        self::assertSame('Burn', $dotCalc[0]['label'] ?? null);
        self::assertArrayHasKey('exhaustion', $dotCalc[0]);
        self::assertSame(0, $dotCalc[0]['resistance'] ?? null);
        self::assertStringContainsString('получает', $dotMessages[0]->getContent());
    }

    /**
     * Задержка яда пропускает тики, затем урон идёт по интервалу и снимает затухание.
     *
     * @return void
     */
    public function testPoisonDelaySkipsTicksThenFires(): void
    {
        $scene = $this->battlePair();
        $version = $this->mutate($scene['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'venom',
            'parameters' => [
                'strength' => ['base' => 4, 'size' => 1],
                'periodicity' => ['kind' => 'literal', 'value' => 1, 'step' => 'turn'],
                'decay' => ['kind' => 'dimensional', 'base' => 1, 'size' => 0],
                'delay' => 2,
                'damage_type_code' => 'crush',
            ],
        ]]);

        $first = $this->endTurn($scene['gameId'], $scene['battleId'], 'venom-delay-1', 2, $version);
        self::assertTrue($first['success'], json_encode($first));
        $heroVersion = $this->characterFacade()->get($scene['hero'])->getActualVersion();
        $rows = $this->rowsByCode($scene['hero']);
        self::assertSame(1, $rows['venom']['parameters']['delay']);
        self::assertArrayNotHasKey('hurt', $rows);
        self::assertArrayNotHasKey('tired', $rows);
        self::assertSame([], $this->chatMessagesOfKind($scene['gameId'], 'dot'));

        $second = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'venom-ally',
            $first['data']['version'],
            $this->characterFacade()->get($scene['ally'])->getActualVersion(),
        );
        self::assertTrue($second['success'], json_encode($second));
        self::assertSame($heroVersion, $this->characterFacade()->get($scene['hero'])->getActualVersion());

        $third = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'venom-delay-2',
            $second['data']['version'],
            $heroVersion,
        );
        self::assertTrue($third['success'], json_encode($third));
        $rows = $this->rowsByCode($scene['hero']);
        self::assertSame(0, $rows['venom']['parameters']['delay']);
        self::assertSame(['base' => 7, 'size' => 0], $rows['venom']['parameters']['strength'] ?? null);
        self::assertArrayNotHasKey('hurt', $rows);
        self::assertGreaterThan(0, $rows['tired']['value'] ?? 0);
        $dotMessages = $this->chatMessagesOfKind($scene['gameId'], 'dot');
        self::assertNotEmpty($dotMessages);
        self::assertNotEmpty($this->attachmentsOfType($dotMessages, 'roll'));
        self::assertNotEmpty($this->attachmentsOfType($dotMessages, 'injury-details'));
    }

    /**
     * Конец хода видит наложенное состояние: пул меньше, лист чист.
     *
     * @return void
     */
    public function testEndTurnRefillUsesRuntimeStateLimit(): void
    {
        $scene = $this->battlePair();
        $this->addRuntimeState($scene['gameId'], $scene['battleId'], $scene['hero'], 'enfeebling-touch');
        $version = $this->characterFacade()->get($scene['hero'])->getActualVersion();

        $ended = $this->endTurn($scene['gameId'], $scene['battleId'], 'runtime-limit', 2, $version);

        self::assertTrue($ended['success'], json_encode($ended));
        self::assertSame(3, $this->apOf($scene['hero']));
        self::assertArrayNotHasKey('sluggish', $this->rowsByCode($scene['hero']));
        self::assertCount(0, $this->activeEffectRows($scene['battleId']));
    }

    /**
     * Хранимая «Слабость» и наложенная не дают двойного штрафа.
     *
     * @return void
     */
    public function testEndTurnRefillDoesNotStackStoredWeakness(): void
    {
        $scene = $this->battlePair();
        $version = $this->mutate($scene['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'weak',
        ]]);
        $this->addRuntimeState($scene['gameId'], $scene['battleId'], $scene['hero'], 'weak-touch');

        $ended = $this->endTurn($scene['gameId'], $scene['battleId'], 'runtime-weak', 2, $version);

        self::assertTrue($ended['success'], json_encode($ended));
        self::assertSame(3, $this->apOf($scene['hero']));
        self::assertArrayHasKey('weak', $this->rowsByCode($scene['hero']));
        self::assertCount(0, $this->activeEffectRows($scene['battleId']));
    }

    /**
     * Периодический урон наложенного эффекта бьёт в конце хода цели.
     *
     * @return void
     */
    public function testEndTurnHitsRuntimeDamageOverTime(): void
    {
        $scene = $this->battlePair();
        $this->addRuntimeState($scene['gameId'], $scene['battleId'], $scene['hero'], 'fester-touch');
        $version = $this->characterFacade()->get($scene['hero'])->getActualVersion();

        $ended = $this->endTurn($scene['gameId'], $scene['battleId'], 'runtime-dot', 2, $version);

        self::assertTrue($ended['success'], json_encode($ended));
        $rows = $this->rowsByCode($scene['hero']);
        self::assertArrayNotHasKey('hurt', $rows);
        self::assertArrayNotHasKey('fester', $rows);
        self::assertCount(0, $this->activeEffectRows($scene['battleId']));
    }

    /**
     * Наложенное состояние героя на один ход.
     *
     * @param int $gameId Игра.
     * @param int $battleId Бой.
     * @param int $characterId Герой.
     * @param string $cardCode Карточка-источник.
     *
     * @return void
     */
    private function addRuntimeState(int $gameId, int $battleId, int $characterId, string $cardCode): void
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $sessionId = (new GameSessionRepository($gateway))->findSessionId($gameId);
        self::assertIsInt($sessionId);

        (new GameActiveEffectRepository($gateway))->add(new GameActiveEffectNew(
            $gameId,
            $sessionId,
            $battleId,
            'spell',
            $cardCode,
            'character',
            $characterId,
            'character',
            $characterId,
            'lingering',
            'turn',
            1,
            1,
            ['base' => 1, 'size' => 0],
            [],
            0,
            'character:' . $characterId,
        ));
    }

    /**
     * Строки длительных эффектов боя.
     *
     * @param int $battleId Бой.
     *
     * @return array<int, \Mifrial\Roleplay\Game\Dto\GameActiveEffectRecord> Строки.
     */
    private function activeEffectRows(int $battleId): array
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return (new GameActiveEffectRepository($gateway))->findForBattle($battleId);
    }

    /**
     * Повтор того же body не тикает лист и не двигает курсор.
     *
     * @return void
     */
    public function testReplayDoesNotTickAgain(): void
    {
        $scene = $this->battlePair();
        $version = $this->mutate($scene['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'nick',
            'value' => 6,
            'parameters' => [
                'bandage' => 0,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ]]);
        $body = [
            'gameId' => $scene['gameId'],
            'battleId' => $scene['battleId'],
            'idempotencyKey' => 'replay',
            'expectedBattleVersion' => 2,
            'expectedSheetVersion' => $version,
        ];
        $first = $this->dispatch('game.endTurn', $body);
        self::assertTrue($first['success'], json_encode($first));
        $sheet = $this->characterFacade()->get($scene['hero'])->getActualVersion();
        $cursor = $this->battleRow($scene['battleId'])['active_index'];
        $blood = $this->rowsByCode($scene['hero'])['blood']['value'];
        $second = $this->dispatch('game.endTurn', $body);
        self::assertTrue($second['success'], json_encode($second));
        self::assertEquals($first['data'], $second['data']);
        self::assertSame($sheet, $this->characterFacade()->get($scene['hero'])->getActualVersion());
        self::assertSame($cursor, $this->battleRow($scene['battleId'])['active_index']);
        self::assertSame($blood, $this->rowsByCode($scene['hero'])['blood']['value']);
    }

    /**
     * Конфликт версии не пишет лист и курсор.
     *
     * @return void
     */
    public function testVersionConflictWritesNothing(): void
    {
        $scene = $this->battlePair();
        $version = $this->mutate($scene['hero'], [[
            'kind' => 'putState',
            'stateRuleCode' => 'nick',
            'value' => 4,
            'parameters' => [
                'bandage' => 0,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ]]);
        $battleBefore = $this->battleRow($scene['battleId'])['state_version'];
        $refused = $this->endTurn($scene['gameId'], $scene['battleId'], 'stale', $battleBefore, $version - 1);
        self::assertSame('GAME_CONFLICT', $refused['error']['code'] ?? null, json_encode($refused));
        self::assertSame($version, $this->characterFacade()->get($scene['hero'])->getActualVersion());
        self::assertSame($battleBefore, $this->battleRow($scene['battleId'])['state_version']);
        self::assertSame(0, $this->battleRow($scene['battleId'])['active_index']);
        self::assertArrayNotHasKey('blood', $this->rowsByCode($scene['hero']));
    }

    /**
     * NPC идёт тем же концом хода. Чужой npc.version не пишет.
     *
     * @return void
     */
    public function testNpcEndTurnUsesNpcVersion(): void
    {
        $world = $this->world();
        $gameId = $this->addGame($world->getId());
        $hero = $this->admit($world->getId(), $gameId, 'Hero');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $created = $this->dispatch('game.createNpc', [
            'gameId' => $gameId,
            'name' => 'Guard',
            'visibility' => ['scope' => 'all', 'userIds' => [], 'sections' => []],
        ]);
        self::assertTrue($created['success'], json_encode($created));
        $npcId = $created['data']['npcId'];
        $choices = $created['data']['version']['choices'];
        $choices['raceCode'] = 'human';
        $choices['characteristicPurchases'] = [
            ['characteristicCode' => 'strength', 'cost' => 2],
            ['characteristicCode' => 'stamina', 'cost' => 1],
        ];
        $sheet = $created['data']['version']['sheet'];
        $sheet['characteristicPurchases'] = [
            ['characteristicCode' => 'strength', 'value' => ['base' => 3, 'size' => 0]],
            ['characteristicCode' => 'stamina', 'value' => ['base' => 4, 'size' => 0]],
        ];
        $sheet['states'] = [[
            'stateRuleCode' => 'nick',
            'value' => 8,
            'id' => 1,
            'parameters' => [
                'bandage' => 0,
                'clotting' => 0,
                'internal' => false,
                'aided' => false,
                'heldBy' => null,
            ],
        ]];
        $sheet['resources'] = [['ruleCode' => 'ap', 'current' => 1]];
        $preview = $this->dispatch('game.updateNpc', [
            'gameId' => $gameId,
            'npcId' => $npcId,
            'name' => 'Guard',
            'visibility' => $created['data']['visibility'],
            'choices' => $choices,
            'sheet' => $sheet,
            'expectedNpcActualVersion' => $created['data']['actualVersion'],
        ]);
        self::assertTrue($preview['success'], json_encode($preview));
        self::assertSame('conflicts', $preview['data']['kind'] ?? null, json_encode($preview));
        $saved = $this->dispatch('game.updateNpc', [
            'gameId' => $gameId,
            'npcId' => $npcId,
            'name' => 'Guard',
            'visibility' => $created['data']['visibility'],
            'choices' => $preview['data']['choices'],
            'sheet' => $preview['data']['sheet'],
            'expectedNpcActualVersion' => $created['data']['actualVersion'],
        ]);
        self::assertTrue($saved['success'], json_encode($saved));
        self::assertArrayNotHasKey('kind', $saved['data'] ?? [], json_encode($saved));
        $mutations = $this->gameApplication()->getLocator()->get(ICharacterContainer::class)->get(ICharacterActualMutations::class);
        self::assertInstanceOf(ICharacterActualMutations::class, $mutations);
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $npcVersion = (new GameStrikeSheetWrites($mutations, new GameNpcRepository($gateway)))->write(
            $this->gameFacade()->get($gameId),
            'npc',
            $npcId,
            $this->npcRecord($npcId)->getActualVersion(),
            [[
                'kind' => 'putState',
                'stateRuleCode' => 'nick',
                'value' => 9,
                'parameters' => [
                    'bandage' => 0,
                    'clotting' => 0,
                    'internal' => false,
                    'aided' => false,
                    'heldBy' => null,
                ],
            ]],
        );
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'npc-battle',
            'participants' => [
                ['type' => 'npc', 'id' => $npcId],
                ['type' => 'character', 'id' => $hero],
            ],
        ]);
        self::assertTrue($battle['success'], json_encode($battle));
        $battleId = $battle['data']['battleId'];
        self::assertTrue($this->dispatch('game.rollInitiative', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'npc-roll',
            'expectedVersion' => 1,
        ])['success']);
        $stale = $this->endTurn($gameId, $battleId, 'npc-stale', 2, $npcVersion - 1);
        self::assertSame('GAME_CONFLICT', $stale['error']['code'] ?? null, json_encode($stale));
        self::assertSame($npcVersion, $this->npcRecord($npcId)->getActualVersion());
        self::assertSame(2, $this->battleRow($battleId)['state_version']);
        $ended = $this->endTurn($gameId, $battleId, 'npc-end', 2, $npcVersion);
        self::assertTrue($ended['success'], json_encode($ended));
        $npc = $this->npcRecord($npcId);
        self::assertGreaterThan($npcVersion, $npc->getActualVersion());
        $blood = null;
        foreach ($npc->getVersion()['sheet']['states'] as $row) {
            if (is_array($row) && ($row['stateRuleCode'] ?? null) === 'blood') {
                $blood = $row['value'];
            }
        }
        self::assertSame(8, $blood);
    }

    /**
     * Нехватка F1 пишет слот. Continue на курсоре открывает удар. Отказ инвентаря слот оставляет. Abort и leave снимают его.
     *
     * @return void
     */
    public function testDebtContinueInventoryAbortAndLeave(): void
    {
        $scene = $this->battlePair([[
            'id' => 1,
            'ruleCode' => 'dart',
            'equipped' => true,
            'quantity' => 1,
        ]]);
        $declared = $this->declare($scene, 'short', $this->throwBody($scene['hero'], $scene['ally']));
        self::assertTrue($declared['success'], json_encode($declared));
        self::assertTrue($declared['data']['debt']);
        self::assertSame(0, $this->countActions('strike'));
        self::assertSame(1, $this->inventoryQuantity($scene['hero'], 1));
        $slot = $this->battleRow($scene['battleId'])['action_debt']['character:' . $scene['hero']];
        self::assertGreaterThan(0, $slot['remaining']);
        $passed = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'to-ally',
            $declared['data']['version'],
            $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        );
        self::assertTrue($passed['success'], json_encode($passed));
        self::assertSame(1, $passed['data']['activeIndex']);
        $abortedAway = $this->dispatch('game.abortAction', [
            'gameId' => $scene['gameId'],
            'battleId' => $scene['battleId'],
            'idempotencyKey' => 'abort-ally',
            'expectedBattleVersion' => $passed['data']['version'],
            'expectedSheetVersion' => $this->characterFacade()->get($scene['ally'])->getActualVersion(),
        ]);
        self::assertTrue($abortedAway['success'], json_encode($abortedAway));
        self::assertArrayHasKey('character:' . $scene['hero'], $this->battleRow($scene['battleId'])['action_debt']);
        $back = $this->endTurn(
            $scene['gameId'],
            $scene['battleId'],
            'to-hero',
            $abortedAway['data']['version'],
            $this->characterFacade()->get($scene['ally'])->getActualVersion(),
        );
        self::assertTrue($back['success'], json_encode($back));
        self::assertSame(0, $back['data']['activeIndex']);
        $this->setInventoryQuantity($scene['hero'], 0);
        $continued = $this->dispatch('game.continueAction', [
            'gameId' => $scene['gameId'],
            'battleId' => $scene['battleId'],
            'idempotencyKey' => 'pay',
            'expectedBattleVersion' => $back['data']['version'],
            'expectedSheetVersion' => $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        ]);
        self::assertTrue($continued['success'], json_encode($continued));
        self::assertFalse($continued['data']['opened']);
        self::assertSame(0, $this->countActions('strike'));
        self::assertSame(0, $this->inventoryQuantity($scene['hero'], 1));
        self::assertSame(0, $this->battleRow($scene['battleId'])['action_debt']['character:' . $scene['hero']]['remaining']);

        $cleared = $this->dispatch('game.abortAction', [
            'gameId' => $scene['gameId'],
            'battleId' => $scene['battleId'],
            'idempotencyKey' => 'abort-here',
            'expectedBattleVersion' => $continued['data']['version'],
            'expectedSheetVersion' => $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        ]);
        self::assertTrue($cleared['success'], json_encode($cleared));
        self::assertArrayNotHasKey('character:' . $scene['hero'], $this->battleRow($scene['battleId'])['action_debt']);

        $paid = $this->battlePair([[
            'id' => 1,
            'ruleCode' => 'dart',
            'equipped' => true,
            'quantity' => 1,
        ]]);
        $opened = $this->declare($paid, 'full-debt', $this->throwBody($paid['hero'], $paid['ally']));
        self::assertTrue($opened['data']['debt'] ?? false, json_encode($opened));
        $cycle = $this->endTurn(
            $paid['gameId'],
            $paid['battleId'],
            'cycle-out',
            $opened['data']['version'],
            $this->characterFacade()->get($paid['hero'])->getActualVersion(),
        );
        $cycle = $this->endTurn(
            $paid['gameId'],
            $paid['battleId'],
            'cycle-back',
            $cycle['data']['version'],
            $this->characterFacade()->get($paid['ally'])->getActualVersion(),
        );
        $finished = $this->dispatch('game.continueAction', [
            'gameId' => $paid['gameId'],
            'battleId' => $paid['battleId'],
            'idempotencyKey' => 'finish',
            'expectedBattleVersion' => $cycle['data']['version'],
            'expectedSheetVersion' => $this->characterFacade()->get($paid['hero'])->getActualVersion(),
        ]);
        self::assertTrue($finished['success'], json_encode($finished));
        self::assertTrue($finished['data']['opened'], json_encode($finished));
        self::assertSame(0, $this->inventoryQuantity($paid['hero'], 1));
        self::assertSame([], $this->battleRow($paid['battleId'])['action_debt']);

        $left = $this->battlePair([[
            'id' => 1,
            'ruleCode' => 'dart',
            'equipped' => true,
            'quantity' => 1,
        ]]);
        $slotOnly = $this->declare($left, 'leave-debt', $this->throwBody($left['hero'], $left['ally']));
        self::assertTrue($slotOnly['data']['debt'] ?? false, json_encode($slotOnly));
        self::assertTrue($this->dispatch('game.leaveCharacter', [
            'gameId' => $left['gameId'],
            'characterId' => $left['hero'],
            'membershipRevision' => 2,
        ])['success']);
        self::assertArrayNotHasKey('character:' . $left['hero'], $this->battleRow($left['battleId'])['action_debt']);
    }

    /**
     * Действие без движения обнуляет текущую скорость актора.
     *
     * @return void
     */
    public function testActionWithoutMovementResetsCurrentSpeed(): void
    {
        $scene = $this->battlePair([], 1);
        $battleId = $scene['battleId'];
        $heroKey = 'character:' . $scene['hero'];
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $gateway->open(GameBattleTable::class)->records()->update($battleId, [
            'current_speed' => [
                $heroKey => ['horizontal' => [
                    'distance' => ['base' => 3, 'size' => 0],
                    'actionPoints' => 1,
                    'direction' => 'front',
                    'step' => ['base' => 1, 'size' => 0],
                    'stepsPerActionPoint' => 3,
                ]],
            ],
        ]);
        $before = $this->battleRow($battleId);
        self::assertSame(3, $before['current_speed'][$heroKey]['horizontal']['stepsPerActionPoint'] ?? null);

        $start = $this->dispatch('game.runAction', [
            'gameId' => $scene['gameId'],
            'battleId' => $battleId,
            'idempotencyKey' => 'reset-speed',
            'expectedVersion' => $before['state_version'],
            'action' => $this->actionEnvelope([
                'actor' => ['type' => 'character', 'id' => $scene['hero']],
                'actionRuleCode' => 'run',
                'expectedSheetVersion' => $this->characterFacade()->get($scene['hero'])->getActualVersion(),
                'followUpTargetKey' => null,
                'processRuleCode' => 'run',
            ]),
        ]);
        self::assertTrue($start['success'], json_encode($start));

        $after = $this->battleRow($battleId);
        self::assertSame([], $after['current_speed'][$heroKey] ?? null);
    }

    /**
     * Описательный шаг без ОД пишет слот, continue исполняет его после конца хода.
     *
     * @return void
     */
    public function testDescriptiveStepDebtPaysOnContinue(): void
    {
        $scene = $this->battlePair([], 1);
        $gameId = $scene['gameId'];
        $battleId = $scene['battleId'];
        $heroKey = 'character:' . $scene['hero'];
        $start = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'run-start',
            'expectedVersion' => $this->battleRow($battleId)['state_version'],
            'action' => $this->actionEnvelope([
                'actor' => ['type' => 'character', 'id' => $scene['hero']],
                'actionRuleCode' => 'run',
                'expectedSheetVersion' => $this->characterFacade()->get($scene['hero'])->getActualVersion(),
                'followUpTargetKey' => null,
                'processRuleCode' => 'run',
            ]),
        ]);
        self::assertTrue($start['success'], json_encode($start));
        self::assertSame(0, $this->apOf($scene['hero']));

        $debt = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'run-continue',
            'expectedVersion' => $start['data']['version'],
            'action' => $this->actionEnvelope([
                'actor' => ['type' => 'character', 'id' => $scene['hero']],
                'actionRuleCode' => 'run',
                'expectedSheetVersion' => $this->characterFacade()->get($scene['hero'])->getActualVersion(),
                'followUpTargetKey' => null,
                'processRuleCode' => 'run',
                'processStepCode' => 'run-continue',
            ]),
        ]);
        self::assertTrue($debt['success'], json_encode($debt));
        self::assertTrue($debt['data']['debt'] ?? false, json_encode($debt));
        self::assertFalse($debt['data']['opened'] ?? true, json_encode($debt));
        $slot = $this->battleRow($battleId)['action_debt'][$heroKey] ?? null;
        self::assertIsArray($slot);
        self::assertSame(1, $slot['remaining']);
        self::assertSame('action', $slot['kind'] ?? null);

        $passed = $this->endTurn(
            $gameId,
            $battleId,
            'run-pass',
            $debt['data']['version'],
            $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        );
        self::assertTrue($passed['success'], json_encode($passed));
        $back = $this->endTurn(
            $gameId,
            $battleId,
            'run-back',
            $passed['data']['version'],
            $this->characterFacade()->get($scene['ally'])->getActualVersion(),
        );
        self::assertTrue($back['success'], json_encode($back));

        $continued = $this->dispatch('game.continueAction', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'run-pay',
            'expectedBattleVersion' => $back['data']['version'],
            'expectedSheetVersion' => $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        ]);
        self::assertTrue($continued['success'], json_encode($continued));
        self::assertTrue($continued['data']['opened'] ?? false, json_encode($continued));
        self::assertSame(3, $this->apOf($scene['hero']));
        self::assertArrayNotHasKey($heroKey, $this->battleRow($battleId)['action_debt']);
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        self::assertNull((new GameProcessRepository($gateway))->findOpenForActor($battleId, 'character', $scene['hero']));
    }

    /**
     * Выбывший теряет слот. Нет прежней пары — active_index 0.
     *
     * @return void
     */
    public function testRosterDropsDepartedDebtAndResetsMissingCursor(): void
    {
        $scene = $this->battlePair([[
            'id' => 1,
            'ruleCode' => 'dart',
            'equipped' => true,
            'quantity' => 1,
        ]]);
        $declared = $this->declare($scene, 'roster-debt', $this->throwBody($scene['hero'], $scene['ally']));
        self::assertTrue($declared['success'], json_encode($declared));
        $dropped = $this->dispatch('game.setBattleRoster', [
            'gameId' => $scene['gameId'],
            'battleId' => $scene['battleId'],
            'idempotencyKey' => 'drop-hero',
            'expectedVersion' => $declared['data']['version'],
            'participants' => [
                ['type' => 'character', 'id' => $scene['ally']],
            ],
        ]);
        self::assertTrue($dropped['success'], json_encode($dropped));
        $row = $this->battleRow($scene['battleId']);
        self::assertArrayNotHasKey('character:' . $scene['hero'], $row['action_debt']);
        self::assertSame(0, $row['active_index']);

        $kept = $this->battlePair([[
            'id' => 1,
            'ruleCode' => 'dart',
            'equipped' => true,
            'quantity' => 1,
        ]]);
        $keptDebt = $this->declare($kept, 'kept-debt', $this->throwBody($kept['hero'], $kept['ally']));
        $moved = $this->endTurn(
            $kept['gameId'],
            $kept['battleId'],
            'ally-turn',
            $keptDebt['data']['version'],
            $this->characterFacade()->get($kept['hero'])->getActualVersion(),
        );
        self::assertSame(1, $moved['data']['activeIndex']);
        $still = $this->dispatch('game.setBattleRoster', [
            'gameId' => $kept['gameId'],
            'battleId' => $kept['battleId'],
            'idempotencyKey' => 'drop-other',
            'expectedVersion' => $moved['data']['version'],
            'participants' => [
                ['type' => 'character', 'id' => $kept['hero']],
                ['type' => 'character', 'id' => $kept['ally']],
            ],
        ]);
        self::assertTrue($still['success'], json_encode($still));
        $keptRow = $this->battleRow($kept['battleId']);
        self::assertSame(1, $keptRow['active_index']);
        self::assertArrayHasKey('character:' . $kept['hero'], $keptRow['action_debt']);
    }

    /**
     * T5-B: declare без инициативы открывает удар.
     *
     * @return void
     */
    public function testDeclareWithoutInitiativeStillOpens(): void
    {
        $world = $this->world();
        $gameId = $this->addGame($world->getId());
        $hero = $this->admit($world->getId(), $gameId, 'Hero');
        $ally = $this->admit($world->getId(), $gameId, 'Ally');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'no-roll',
            'participants' => [
                ['type' => 'character', 'id' => $hero],
                ['type' => 'character', 'id' => $ally],
            ],
        ]);
        self::assertTrue($battle['success'], json_encode($battle));
        self::assertNull($this->battleRow($battle['data']['battleId'])['turn_order']);
        $opened = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battle['data']['battleId'],
            'idempotencyKey' => 'free-declare',
            'expectedVersion' => 1,
            'action' => $this->strikeEnvelope($this->strike($hero, $ally, 'swing')),
        ]);
        self::assertTrue($opened['success'], json_encode($opened));
        self::assertArrayNotHasKey('debt', $opened['data']);
        self::assertSame(1, $this->countActions('strike'));
    }

    /**
     * Текущее значение пула ОД.
     *
     * @param int $characterId Персонаж.
     *
     * @return int Значение.
     */
    private function apOf(int $characterId): int
    {
        $resources = $this->characterFacade()->get($characterId)->getSheet()['resources'] ?? [];
        self::assertIsArray($resources);
        foreach ($resources as $row) {
            if (is_array($row) && ($row['ruleCode'] ?? null) === 'ap') {
                self::assertIsInt($row['current'] ?? null);

                return $row['current'];
            }
        }

        self::fail('Action points are missing');
    }

    /**
     * @param array<int, array<string, mixed>> $operations Операции.
     *
     * @return int Версия листа.
     */
    private function mutate(int $characterId, array $operations): int
    {
        $mutations = $this->gameApplication()->getLocator()->get(ICharacterContainer::class)->get(ICharacterActualMutations::class);
        self::assertInstanceOf(ICharacterActualMutations::class, $mutations);
        $current = $this->characterFacade()->get($characterId)->getActualVersion();

        return $mutations->apply($characterId, $current, $operations)->getActualVersion();
    }

    /**
     * @param array<int, array<string, mixed>> $inventory Инвентарь героя.
     *
     * @return array{gameId: int, battleId: int, hero: int, ally: int}
     */
    private function battlePair(array $inventory = [], int $heroAp = 4, bool $withDeath = false): array
    {
        $world = $this->world($withDeath);
        $gameId = $this->addGame($world->getId());
        $hero = $this->admit($world->getId(), $gameId, 'Hero', $inventory, $heroAp);
        $ally = $this->admit($world->getId(), $gameId, 'Ally');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'battle-' . $hero,
            'participants' => [
                ['type' => 'character', 'id' => $hero],
                ['type' => 'character', 'id' => $ally],
            ],
        ]);
        self::assertTrue($battle['success'], json_encode($battle));
        $rolled = $this->dispatch('game.rollInitiative', [
            'gameId' => $gameId,
            'battleId' => $battle['data']['battleId'],
            'idempotencyKey' => 'roll-' . $hero,
            'expectedVersion' => 1,
        ]);
        self::assertTrue($rolled['success'], json_encode($rolled));
        self::assertSame(0, $this->battleRow($battle['data']['battleId'])['active_index']);
        if ($heroAp !== 4) {
            $this->mutate($hero, [['kind' => 'setResourceCurrent', 'resourceCode' => 'ap', 'current' => $heroAp]]);
        }

        return [
            'gameId' => $gameId,
            'battleId' => $battle['data']['battleId'],
            'hero' => $hero,
            'ally' => $ally,
        ];
    }

    /**
     * @param array{gameId: int, battleId: int} $scene Сцена.
     * @param array<string, mixed> $attack Тело.
     *
     * @return array<string, mixed> Ответ.
     */
    private function declare(array $scene, string $key, array $attack): array
    {
        return $this->dispatch('game.runAction', [
            'gameId' => $scene['gameId'],
            'battleId' => $scene['battleId'],
            'idempotencyKey' => $key,
            'expectedVersion' => $this->battleRow($scene['battleId'])['state_version'],
            'action' => $this->strikeEnvelope($attack),
        ]);
    }

    /**
     * @return array<string, mixed> Ответ.
     */
    private function endTurn(int $gameId, int $battleId, string $key, int $battleVersion, int $sheetVersion): array
    {
        return $this->dispatch('game.endTurn', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => $key,
            'expectedBattleVersion' => $battleVersion,
            'expectedSheetVersion' => $sheetVersion,
        ]);
    }

    /**
     * @return array<string, mixed> Атака.
     */
    private function strike(int $attackerId, int $defenderId, string $action): array
    {
        return [
            'attacker' => ['type' => 'character', 'id' => $attackerId],
            'defender' => ['type' => 'character', 'id' => $defenderId],
            'actionRuleCode' => $action,
            'itemInventoryId' => 1,
            'itemRuleCode' => 'sword',
            'profileType' => 'strike',
            'profileIndex' => 0,
        ];
    }

    /**
     * @return array<string, mixed> Бросок.
     */
    private function throwBody(int $attackerId, int $defenderId): array
    {
        return [
            'attacker' => ['type' => 'character', 'id' => $attackerId],
            'defender' => ['type' => 'character', 'id' => $defenderId],
            'actionRuleCode' => 'heavy',
            'itemInventoryId' => 1,
            'itemRuleCode' => 'dart',
            'profileType' => 'throw',
            'profileIndex' => 0,
            'conditions' => [
                'distance' => [
                    'type' => 'ipari',
                    'value' => ['type' => 'fixed', 'value' => 0],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed> Строка боя.
     */
    private function battleRow(int $battleId): array
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $row = $gateway->open(GameBattleTable::class)->records()->getById($battleId);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * Метка боя.
     *
     * @param int $subject Кому.
     * @param array{type: string, id: int} $attacker Атакующий.
     * @param array{type: string, id: int}|null $expires Актор срока или атакующий.
     *
     * @return array<string, mixed> Метка.
     */
    private function battleMark(int $subject, array $attacker, ?array $expires = null): array
    {
        $expires ??= $attacker;

        return [
            'subject' => ['type' => 'character', 'id' => $subject],
            'kind' => 'advantage',
            'value' => -2,
            'source_code' => 'circumstances',
            'source_rule_code' => 'obman',
            'scope' => ['defense_against' => $attacker],
            'consumes' => 'first_defense',
            'expires' => ['kind' => 'turn', 'of' => $expires],
        ];
    }

    /**
     * Сообщения игрового чата заданного вида треда.
     *
     * @param int $gameId Игра.
     * @param string $kind Вид треда.
     *
     * @return array<int, MessageRecord> Сообщения.
     */
    private function chatMessagesOfKind(int $gameId, string $kind): array
    {
        $chatId = $this->gameFacade()->get($gameId)->getGameChatId();
        self::assertIsInt($chatId);
        $chats = $this->gameApplication()->getLocator()->get(IChatContainer::class)->get(IChats::class);
        self::assertInstanceOf(IChats::class, $chats);
        $messages = array_reverse($chats->findMessagePage($chatId, $this->ownerUserId, 100, 0)->getItems());

        return array_values(array_filter(
            $messages,
            fn (MessageRecord $message): bool => ($this->threadOf($message)['kind'] ?? null) === $kind,
        ));
    }

    /**
     * Тред сообщения.
     *
     * @param MessageRecord $message Сообщение.
     *
     * @return array<string, mixed>|null Тред или null.
     */
    private function threadOf(MessageRecord $message): ?array
    {
        foreach ($message->getAttachments() as $attachment) {
            if (($attachment['type'] ?? null) !== 'chat_system') {
                continue;
            }
            $thread = $attachment['payload']['thread'] ?? null;
            if (is_array($thread)) {
                return $thread;
            }
        }

        return null;
    }

    /**
     * Payload-ы вложений заданного типа.
     *
     * @param array<int, MessageRecord> $messages Сообщения.
     * @param string $type Тип.
     *
     * @return array<int, mixed> Payload-ы.
     */
    private function attachmentsOfType(array $messages, string $type): array
    {
        $found = [];
        foreach ($messages as $message) {
            foreach ($message->getAttachments() as $attachment) {
                if (($attachment['type'] ?? null) === $type) {
                    $found[] = $attachment['payload'] ?? null;
                }
            }
        }

        return $found;
    }

    /**
     * @return list<array<string, mixed>> Строки.
     */
    private function states(int $characterId): array
    {
        $states = $this->characterFacade()->get($characterId)->getSheet()['states'] ?? [];
        self::assertIsArray($states);

        return $states;
    }

    /**
     * @return array<string, array<string, mixed>> Код → строка.
     */
    private function rowsByCode(int $characterId): array
    {
        $indexed = [];
        foreach ($this->states($characterId) as $row) {
            if (is_array($row) && is_string($row['stateRuleCode'] ?? null)) {
                $indexed[$row['stateRuleCode']] = $row;
            }
        }

        return $indexed;
    }

    /**
     * Эффективный итог состояния после пересчёта листа.
     *
     * @param int $characterId Персонаж.
     * @param string $code Код состояния.
     *
     * @return int Итог.
     */
    private function stateTotal(int $characterId, string $code): int
    {
        $character = $this->characterFacade()->get($characterId);
        $engines = $this->gameApplication()->getLocator()->get(ICharacterContainer::class)->get(ICharacterSheetEngines::class);
        self::assertInstanceOf(ICharacterSheetEngines::class, $engines);
        $built = $engines->build(
            $character->getChoices(),
            $character->getSpaceId(),
            $character->getRulesRevision(),
            null,
            $character->getSheet(),
        );
        $fields = $built['sheet']['stateFields'] ?? [];
        $entry = is_array($fields) && is_array($fields[$code] ?? null) ? $fields[$code] : null;

        return is_array($entry) && is_int($entry['total'] ?? null) ? $entry['total'] : 0;
    }

    private function setInventoryQuantity(int $characterId, int $quantity): void
    {
        $character = $this->characterFacade()->get($characterId);
        $choices = $character->getChoices();
        foreach ($choices['inventory'] as $index => $row) {
            if (is_array($row) && ($row['id'] ?? null) === 1) {
                $choices['inventory'][$index]['quantity'] = $quantity;
            }
        }
        $this->characterFacade()->replaceMigrated(
            $characterId,
            $character->getName(),
            true,
            $choices,
            $character->getSheet(),
            $this->worldRevision(),
            $character->getActualVersion(),
        );
    }

    private function npcRecord(int $npcId): \Mifrial\Roleplay\Game\Dto\GameNpcRecord
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return (new GameNpcRepository($gateway))->getById($npcId);
    }

    private function inventoryQuantity(int $characterId, int $inventoryId): int
    {
        foreach ($this->characterFacade()->get($characterId)->getChoices()['inventory'] as $row) {
            if (is_array($row) && ($row['id'] ?? null) === $inventoryId) {
                return is_int($row['quantity'] ?? null) ? $row['quantity'] : 0;
            }
        }

        self::fail('Inventory row is missing');
    }

    /**
     * @param class-string $table Таблица.
     */
    private function countAll(string $table): int
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return count($gateway->open($table)->records()->getList(new \Mifrial\Core\SmartTable\Dto\ListQuery(
            null,
            ['id' => 'ASC'],
            \Mifrial\Core\SmartTable\Dto\ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ))->rows());
    }

    /**
     * @param array<int, mixed> $inventory Инвентарь.
     */
    private function admit(int $spaceId, int $gameId, string $name, array $inventory = [], int $ap = 4): int
    {
        $characterId = $this->characterFacade()->add(NewCharacter::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'spaceId' => $spaceId,
            'rulesRevision' => $this->worldRevision(),
            'name' => $name,
            'choices' => ['race' => 'human'],
            'sheet' => ['hp' => 1],
            'visibilityFields' => [],
            'active' => true,
        ]));
        $rows = $inventory === [] ? [[
            'id' => 1,
            'ruleCode' => 'sword',
            'equipped' => true,
            'quantity' => 1,
        ]] : $inventory;
        $this->characterFacade()->replaceMigrated(
            $characterId,
            $name,
            true,
            [
                'name' => $name,
                'raceCode' => 'human',
                'abilities' => [],
                'inventory' => $rows,
                'characteristicPurchases' => [
                    ['characteristicCode' => 'strength', 'cost' => 2],
                    ['characteristicCode' => 'stamina', 'cost' => 1],
                    ['characteristicCode' => 'will', 'cost' => 0],
                ],
                'customRules' => [],
                'limits' => [],
                'money' => 0,
                'active' => true,
            ],
            [
                'abilityLevels' => [],
                'resources' => [['ruleCode' => 'ap', 'current' => $ap]],
                'characteristicPurchases' => [
                    ['characteristicCode' => 'strength', 'value' => ['base' => 3, 'size' => 0]],
                    ['characteristicCode' => 'stamina', 'value' => ['base' => 4, 'size' => 0]],
                    ['characteristicCode' => 'will', 'value' => ['base' => 0, 'size' => 0]],
                ],
            ],
            2,
            1,
        );
        $this->membershipFacade()->submit($gameId, $characterId, $this->ownerUserId);
        $this->membershipFacade()->approve($gameId, $characterId, 2, 1);

        return $characterId;
    }

    private function addGame(int $spaceId): int
    {
        return $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Tale',
            'status' => 'draft',
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $spaceId,
            'rulesRevision' => $this->worldRevision(),
            'osPointsLimit' => null,
            'olPointsLimit' => null,
            'orPointsLimit' => null,
            'moneyLimit' => null,
        ]));
    }

    /**
     * @param array<int, string> $permissionKeys Ключи.
     */
    private function setActor(int $userId, array $permissionKeys): void
    {
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->requestContext->setActor(new RequestActor($userId, $permissionKeys, false));
    }

    /**
     * @param string $action Код.
     * @param mixed $payload Тело.
     *
     * @return array<string, mixed> Конверт.
     */
    private function dispatch(string $action, mixed $payload): array
    {
        return $this->gameApplication()->dispatch($action, $payload)->toArray();
    }

    private function worldRevision(): int
    {
        return $this->worldRevision ?? throw new RuntimeException('World revision was not published');
    }

    /**
     * Типы эффектов ожидания.
     *
     * @param array<int, mixed> $entries Записи.
     *
     * @return list<string> Типы.
     */
    private function waitEffectTypes(array $entries): array
    {
        $types = [];
        foreach ($entries as $entry) {
            $effect = is_array($entry) ? ($entry['effect'] ?? null) : null;
            if (is_array($effect) && is_string($effect['type'] ?? null)) {
                $types[] = $effect['type'];
            }
        }

        return $types;
    }

    /**
     * @return RuleSpaceRecord Мир.
     */
    private function world(bool $withDeath = false): RuleSpaceRecord
    {
        $mechanics = $this->gameApplication()->getLocator()->get(IMechanicContainer::class)->get(IMechanics::class);
        self::assertInstanceOf(IMechanics::class, $mechanics);
        $rollId = $this->mechanicId($mechanics, 'plain_roll');
        $world = $this->addWorldWithRevision('end-turn-' . substr(uniqid('', true), -8));
        $flags = [
            'zones' => ['or' => ['kind' => 'automatic']],
            'distinct_weapons' => false,
            'same_weapon' => false,
            'lift_parent_max_weapons' => false,
            'peak_concentration' => false,
            'will_focus' => false,
            'long_tension' => false,
            'multiple' => false,
        ];
        $check = [
            'allow_characteristic_override' => false,
            'allowed_modes' => 'both',
            'ordinary_root' => false,
            'concentration_token' => false,
            'willpower' => false,
            'unstable_check' => false,
            'hit_check' => false,
            'initiative' => false,
            'difficulty_input' => ['kind' => 'none', 'state_code' => ''],
        ];
        $maimSpec = [
            'value_type' => 'number',
            'aggregation' => 'max',
            'maim' => true,
            'check_code' => 'maim-check',
        ];
        if ($withDeath) {
            $maimSpec['death_check_code'] = 'check-death';
        }
        $entries = [
            RuleCommitEntry::put('human', new RuleVersionBody('race', 'Human', '', [
                'characteristics' => [[
                    'characteristic_code' => 'strength',
                    'weapon_mastery' => ['profiles' => ['strike', 'throw']],
                    'mode' => 'purchased',
                    'base' => ['base' => 3, 'size' => 0],
                    'purchase' => [['cost' => 2, 'value' => ['base' => 4, 'size' => 0]]],
                ], [
                    'characteristic_code' => 'stamina',
                    'mode' => 'purchased',
                    'base' => ['base' => 4, 'size' => 0],
                    'purchase' => [['cost' => 1, 'value' => ['base' => 4, 'size' => 0]]],
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('strength', new RuleVersionBody('characteristic', 'Strength', '', [
                'weapon_mastery' => ['profiles' => ['strike', 'throw']],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('stamina', new RuleVersionBody('characteristic', 'Stamina', '', [
                'damage_endurance' => true,
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('will', new RuleVersionBody('characteristic', 'Will', '', [
                'willpower' => true,
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('ap', new RuleVersionBody('resource', 'AP', '', [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'turn_refill' => true,
                'limit' => ['base' => 4, 'adjustments' => []],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('swing', new RuleVersionBody('ability', 'Swing', '', [
                'type' => 'action',
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'ap',
                    'amount' => 1,
                ]],
                ...$flags,
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('wait', new RuleVersionBody('ability', 'Ожидание', '', [
                'type' => 'action',
                'combat_action' => 'wait',
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'ap',
                    'amount' => ['type' => 'chosen', 'max' => 'available'],
                    'label' => 'Действие',
                ]],
                ...$flags,
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('heavy', new RuleVersionBody('ability', 'Heavy', '', [
                'type' => 'action',
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'ap',
                    'amount' => 5,
                ]],
                ...$flags,
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('run', new RuleVersionBody('ability', 'Run', '', [
                'type' => 'process',
                'zones' => ['or' => ['kind' => 'automatic']],
                'process' => [
                    'steps' => [[
                        'code' => 'run-start',
                        'name' => 'Бег',
                        'costs' => [['amount' => 1, 'resource_code' => 'ap']],
                        'operations' => [[
                            'type' => 'movement',
                            'allowedDirections' => ['horizontal' => ['front'], 'vertical' => []],
                            'distance' => ['horizontal' => [
                                'min' => ['type' => 'current_movement_step', 'multiplier' => 1],
                                'max' => [
                                    'type' => 'size_gap_times_step',
                                    'characteristic_code_from' => 'strength',
                                    'characteristic_code_to' => 'weight',
                                    'base_steps' => 2,
                                    'gap_multiplier' => 1,
                                ],
                                'minInclusive' => true,
                                'maxInclusive' => true,
                            ]],
                        ]],
                        'description' => 'Часть бега.',
                    ], [
                        'code' => 'run-continue',
                        'name' => 'Продолжение бега',
                        'costs' => [['amount' => 1, 'resource_code' => 'ap']],
                        'operations' => [],
                        'description' => 'Следующая часть бега.',
                    ]],
                    'start_step_code' => 'run-start',
                    'exit_step_codes' => ['run-continue'],
                    'transition' => ['mode' => 'chain', 'direction' => 'forward', 'max_shift' => 1],
                    'failure' => 'end_action',
                ],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('sword', new RuleVersionBody('item', 'Sword', '', [
                'category' => 'weapon',
                'proficiency_family_code' => 'melee',
                'weapon' => ['weapon_profiles' => [['type' => 'strike', 'distance' => ['min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]], 'max' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]]]]]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('dart', new RuleVersionBody('item', 'Dart', '', [
                'category' => 'weapon',
                'proficiency_family_code' => 'thrown',
                'weapon' => ['weapon_profiles' => [['type' => 'throw', 'distance' => ['min' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 0]], 'max' => null], 'falloff' => ['type' => 'ipari', 'value' => ['type' => 'fixed', 'value' => 5]]]]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('crush', new RuleVersionBody('damage_type', 'Crush', '', [
                'forms' => ['genitive' => 'crush', 'dative' => 'crush'],
                'defense_ignored' => false,
                'modifies_spell_difficulty' => false,
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('hurt', new RuleVersionBody('state', 'Hurt', '', [
                'value_type' => 'dimensional',
                'aggregation' => 'sum',
                'damage_remainder' => true,
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('tired', new RuleVersionBody('state', 'Tired', '', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'damage_exhaustion' => true,
                'increase_check_code' => 'will-check',
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('weak', new RuleVersionBody('state', 'Weak', '', [
                'value_type' => 'flag',
                'aggregation' => 'max',
                'effects' => [[
                    'type' => 'resource_limit_modify',
                    'resource_code' => 'ap',
                    'amount' => -1,
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('disabled', new RuleVersionBody('state', 'Disabled', '', [
                'value_type' => 'flag',
                'aggregation' => 'max',
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('unconscious', new RuleVersionBody('state', 'Unconscious', '', [
                'value_type' => 'flag',
                'aggregation' => 'max',
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('maim', new RuleVersionBody('state', 'Maim', '', $maimSpec, [], [], 'needs_work')),
            RuleCommitEntry::put('blood', new RuleVersionBody('state', 'Blood', '', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'value_max' => 100,
                'ticks' => [
                    ['type' => 'state_raise', 'target_state_code' => 'tired', 'every' => 10, 'offset' => 0],
                    [
                        'type' => 'state_check',
                        'check_code' => 'maim-check',
                        'target_state_code' => 'maim',
                        'at_least' => 40,
                        'step' => 10,
                        'difficulty' => ['kind' => 'exponential', 'base' => 2],
                        'write' => 'failure',
                        'when' => 'increased',
                    ],
                ],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('gash', new RuleVersionBody('state', 'Gash', '', $this->wound(), [], [], 'needs_work')),
            RuleCommitEntry::put('nick', new RuleVersionBody('state', 'Nick', '', $this->wound(), [], [], 'needs_work')),
            RuleCommitEntry::put('pinch', new RuleVersionBody('state', 'Pinch', '', $this->wound(), [], [], 'needs_work')),
            RuleCommitEntry::put('burn', new RuleVersionBody('state', 'Burn', '', [
                'value_type' => 'number',
                'aggregation' => 'independent',
                'ticks' => [[
                    'type' => 'damage_over_time',
                    'damage' => ['kind' => 'value'],
                    'damage_type_code' => 'crush',
                    'periodicity' => ['kind' => 'literal', 'value' => 1, 'step' => 'turn'],
                    'decay' => ['kind' => 'fixed', 'value' => 4],
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('venom', new RuleVersionBody('state', 'Venom', '', [
                'value_type' => 'flag',
                'aggregation' => 'independent',
                'parameters' => [
                    ['code' => 'strength', 'type' => 'dimensional', 'default' => ['base' => 1, 'size' => 0]],
                    [
                        'code' => 'periodicity',
                        'type' => 'periodicity',
                        'default' => ['kind' => 'literal', 'value' => 1, 'step' => 'turn'],
                    ],
                    ['code' => 'decay', 'type' => 'decay', 'default' => ['kind' => 'fixed', 'value' => 1]],
                    ['code' => 'delay', 'type' => 'int', 'default' => 0],
                    ['code' => 'damage_type_code', 'type' => 'damage_type', 'default' => 'crush'],
                ],
                'ticks' => [[
                    'type' => 'damage_over_time',
                    'damage' => ['kind' => 'parameter', 'parameter' => 'strength'],
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('sluggish', new RuleVersionBody('state', 'Sluggish', '', [
                'value_type' => 'flag',
                'aggregation' => 'independent',
                'effects' => [[
                    'type' => 'resource_limit_modify',
                    'resource_code' => 'ap',
                    'amount' => -1,
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('enfeebling-touch', new RuleVersionBody('ability', 'Enfeebling touch', '', [
                'type' => 'spell',
                'spell' => [
                    'power' => ['base' => 4, 'size' => -1],
                    'control' => ['base' => 4, 'size' => -1],
                    'targeting' => 'none',
                    'duration' => ['type' => 'lingering', 'limit' => ['value' => 1, 'unit' => 'turn']],
                    'effects' => [['type' => 'state', 'state_code' => 'sluggish']],
                ],
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [1]]],
                'hit_resolution' => ['type' => 'attack'],
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'ap',
                    'amount' => 1,
                ], [
                    'type' => 'somatic',
                    'note' => 'touch',
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('weak-touch', new RuleVersionBody('ability', 'Weak touch', '', [
                'type' => 'spell',
                'spell' => [
                    'power' => ['base' => 4, 'size' => -1],
                    'control' => ['base' => 4, 'size' => -1],
                    'targeting' => 'none',
                    'duration' => ['type' => 'lingering', 'limit' => ['value' => 1, 'unit' => 'turn']],
                    'effects' => [['type' => 'state', 'state_code' => 'weak']],
                ],
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [1]]],
                'hit_resolution' => ['type' => 'attack'],
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'ap',
                    'amount' => 1,
                ], [
                    'type' => 'somatic',
                    'note' => 'touch',
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('fester', new RuleVersionBody('state', 'Fester', '', [
                'value_type' => 'number',
                'aggregation' => 'independent',
                'ticks' => [[
                    'type' => 'damage_over_time',
                    'damage' => ['kind' => 'fixed', 'amount' => 1],
                    'damage_type_code' => 'crush',
                    'periodicity' => ['kind' => 'literal', 'value' => 1, 'step' => 'turn'],
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('fester-touch', new RuleVersionBody('ability', 'Fester touch', '', [
                'type' => 'spell',
                'spell' => [
                    'power' => ['base' => 4, 'size' => -1],
                    'control' => ['base' => 4, 'size' => -1],
                    'targeting' => 'none',
                    'duration' => ['type' => 'lingering', 'limit' => ['value' => 1, 'unit' => 'turn']],
                    'effects' => [['type' => 'state', 'state_code' => 'fester']],
                ],
                'zones' => ['or' => ['kind' => 'array', 'levels_cost' => [1]]],
                'hit_resolution' => ['type' => 'attack'],
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'ap',
                    'amount' => 1,
                ], [
                    'type' => 'somatic',
                    'note' => 'touch',
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('roll', new RuleVersionBody('simple', 'Roll', '', [], [], [[
                'mechanic_id' => $rollId,
                'mechanic_payload' => ['type' => 'roll', 'data' => ['diceCount' => 1, 'dieFaces' => 1]],
            ]], 'needs_work')),
            RuleCommitEntry::put('initiative', new RuleVersionBody('check', 'Initiative', '', [
                ...$check,
                'ordinary_root' => true,
                'initiative' => true,
            ], [], [[
                'mechanic_id' => $rollId,
                'mechanic_payload' => ['type' => 'roll', 'data' => ['diceCount' => 1, 'dieFaces' => 1]],
            ]], 'needs_work')),
            RuleCommitEntry::put('clot-check', new RuleVersionBody('check', 'Clot', '', [
                ...$check,
                'roll_pool' => ['dice_count' => 1, 'size' => 0],
            ], [], [[
                'mechanic_id' => $rollId,
                'mechanic_payload' => ['type' => 'roll', 'data' => ['diceCount' => 1, 'dieFaces' => 1]],
            ]], 'needs_work')),
            RuleCommitEntry::put('will-check', new RuleVersionBody('check', 'Will', '', [
                ...$check,
                'willpower' => true,
                'default_efficiency' => 0,
                'roll_pool' => ['dice_count' => 1, 'size' => 0],
                'difficulty_input' => ['kind' => 'from_state', 'state_code' => 'tired'],
                'outcomes' => [
                    ['rating' => -1, 'state_rule_code' => 'weak', 'role' => 'weakness'],
                    ['rating' => -2, 'state_rule_code' => 'disabled', 'role' => 'disabled'],
                    ['max_rating' => -3, 'state_rule_code' => 'unconscious', 'role' => 'unconscious'],
                ],
            ], [], [[
                'mechanic_id' => $rollId,
                'mechanic_payload' => [
                    'type' => 'roll',
                    'data' => ['diceCount' => 1, 'dieFaces' => 1],
                ],
            ]], 'needs_work')),
            RuleCommitEntry::put('maim-check', new RuleVersionBody('check', 'Maim', '', [
                ...$check,
                'roll_pool' => ['dice_count' => 1, 'size' => 0],
            ], [], [[
                'mechanic_id' => $rollId,
                'mechanic_payload' => ['type' => 'roll', 'data' => ['diceCount' => 1, 'dieFaces' => 1]],
            ]], 'needs_work')),
        ];
        if ($withDeath) {
            $entries[] = RuleCommitEntry::put('dead', new RuleVersionBody('state', 'Dead', '', [
                'value_type' => 'flag',
                'aggregation' => 'max',
                'death' => true,
                'effects' => [[
                    'type' => 'resource_limit_set',
                    'resource_code' => 'ap',
                    'value' => 0,
                ]],
            ], [], [], 'needs_work'));
            $entries[] = RuleCommitEntry::put('check-death', new RuleVersionBody('check', 'Проверка на смерть', '', [
                ...$check,
                'allowed_modes' => 'solo',
                'roll_pool' => ['dice_count' => 4, 'size' => 0],
            ], [], [[
                'mechanic_id' => $rollId,
                'mechanic_payload' => ['type' => 'roll', 'data' => ['diceCount' => 4, 'dieFaces' => 6]],
            ]], 'needs_work'));
        }
        $this->worldRevision = $this->gameRuleSpaces()->commit($world->getId(), $entries)->getRevision();

        return $world;
    }

    /**
     * Рана: параметры и тики свёртывания/кровотечения.
     *
     * @return array<string, mixed> Спека.
     */
    private function wound(): array
    {
        $closure = [
            'type' => 'min',
            'items' => [
                ['type' => 'state_field', 'field' => 'value'],
                [
                    'type' => 'add',
                    'items' => [
                        ['type' => 'state_field', 'field' => 'parameters.bandage'],
                        ['type' => 'state_field', 'field' => 'parameters.clotting'],
                    ],
                ],
            ],
        ];

        return [
            'value_type' => 'number',
            'aggregation' => 'independent',
            'parameters' => [
                ['code' => 'bandage', 'type' => 'int', 'default' => 0, 'min' => 0],
                ['code' => 'clotting', 'type' => 'int', 'default' => 0, 'min' => 0],
                ['code' => 'internal', 'type' => 'bool', 'default' => false],
                ['code' => 'aided', 'type' => 'bool', 'default' => false],
                ['code' => 'heldBy', 'type' => 'holder', 'default' => null],
            ],
            'ticks' => [
                [
                    'type' => 'parameter_check',
                    'check_code' => 'clot-check',
                    'parameter' => 'clotting',
                    'on_success' => 'add_rating',
                    'clamp_max' => 'value',
                ],
                [
                    'type' => 'state_add',
                    'target_state_code' => 'blood',
                    'amount' => [
                        'type' => 'max',
                        'items' => [
                            ['type' => 'fixed', 'value' => 0],
                            [
                                'type' => 'subtract',
                                'items' => [
                                    ['type' => 'state_field', 'field' => 'value'],
                                    [
                                        'type' => 'if',
                                        'condition' => ['type' => 'is_set', 'field' => 'parameters.heldBy'],
                                        'then' => [
                                            'type' => 'max',
                                            'items' => [['type' => 'fixed', 'value' => 1], $closure],
                                        ],
                                        'else' => $closure,
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'per_unit' => false,
                ],
            ],
        ];
    }

    private function mechanicId(IMechanics $mechanics, string $code): int
    {
        try {
            return $mechanics->add($code, $code, '', '1.0.0');
        } catch (MechanicInvalidException) {
            return $mechanics->getByCodeVersion($code, '1.0.0')->getId();
        }
    }
}
