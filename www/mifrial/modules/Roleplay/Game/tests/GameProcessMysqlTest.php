<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Character\Dto\NewCharacter;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Container\IGameContainer;
use Mifrial\Roleplay\Game\Interface\Service\IGameProcesses;
use Mifrial\Roleplay\Game\Service\GamePermissionKeys;
use Mifrial\Roleplay\Game\Table\GameProcessTable;
use Mifrial\Roleplay\Game\Table\GameSessionTable;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceRecord;
use PHPUnit\Framework\TestCase;

final class GameProcessMysqlTest extends TestCase
{
    use GameMysqlFixture;

    private ?IRequestContext $requestContext = null;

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
     * open и resolve не пишут лист.
     *
     * @return void
     */
    public function testOpenAndResolveDoNotWriteSheet(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $sheet = $this->characterFacade()->get($characterId)->getSheet();
        $actual = $this->characterFacade()->get($characterId)->getActualVersion();
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE, GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'b1',
            'participants' => [['type' => 'character', 'id' => $characterId]],
        ]);
        self::assertTrue($battle['success']);
        $session = $this->processes()->open($gameId, null, 'character', $characterId);
        $fight = $this->processes()->open($gameId, $battle['data']['battleId'], 'character', $characterId);
        self::assertSame('open', $session['status']);
        self::assertNull($session['battleId']);
        self::assertSame($battle['data']['battleId'], $fight['battleId']);
        self::assertSame('resolved', $this->processes()->resolve($session['processId'])['status']);
        self::assertSame($sheet, $this->characterFacade()->get($characterId)->getSheet());
        self::assertSame($actual, $this->characterFacade()->get($characterId)->getActualVersion());
        self::assertSame(
            [
                'id',
                'session_id',
                'battle_id',
                'participant_type',
                'participant_id',
                'status',
                'process_rule_code',
                'current_step_code',
                'step_status',
                'counters',
                'weapon_use_counts',
                'last_target_type',
                'last_target_id',
            ],
            array_keys($this->rows()[0]),
        );
        $missing = $this->processes();
        $this->expectException(GameNotFoundException::class);
        $missing->resolve(999999);
    }

    /**
     * Чужой участник и чужой бой не пишут строку.
     *
     * @return void
     */
    public function testOpenRejectsOutsider(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->addGame($world->getId());
        $inside = $this->admit($world->getId(), $gameId, 'Hero');
        $outside = $this->addCharacter($world->getId(), 'Other');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE, GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        try {
            $this->processes()->open($gameId, null, 'character', $outside);
            self::fail('outsider');
        } catch (GameNotFoundException $exception) {
            self::assertSame('GAME_NOT_FOUND', $exception->getErrorCode());
        }

        self::assertSame([], $this->rows());
        $this->expectException(GameNotFoundException::class);
        $this->processes()->open($gameId, 999999, 'character', $inside);
    }

    /**
     * Return гасит open этой сессии и оставляет resolved.
     *
     * @return void
     */
    public function testReturnCancelsOpenAndKeepsResolved(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $otherId = $this->admit($world->getId(), $gameId, 'Ally');
        $actual = $this->characterFacade()->get($characterId)->getActualVersion();
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE, GamePermissionKeys::MODERATE, GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'b1',
            'participants' => [
                ['type' => 'character', 'id' => $characterId],
                ['type' => 'character', 'id' => $otherId],
            ],
        ]);
        $session = $this->processes()->open($gameId, null, 'character', $characterId);
        $fight = $this->processes()->open($gameId, $battle['data']['battleId'], 'character', $characterId);
        $kept = $this->processes()->resolve($this->processes()->open($gameId, null, 'character', $characterId)['processId']);
        $other = $this->processes()->open($gameId, null, 'character', $otherId);
        $returned = $this->dispatch('game.returnCharacter', [
            'gameId' => $gameId,
            'characterId' => $characterId,
            'membershipRevision' => 2,
            'reason' => 'fix',
        ]);
        self::assertTrue($returned['success']);
        self::assertSame('active', $returned['data']['status']);
        self::assertSame('cancelled', $this->processStatus($session['processId']));
        self::assertSame('cancelled', $this->processStatus($fight['processId']));
        self::assertSame('resolved', $this->processStatus($kept['processId']));
        self::assertSame('open', $this->processStatus($other['processId']));
        self::assertSame($actual, $this->characterFacade()->get($characterId)->getActualVersion());
    }

    /**
     * Reject и leave open не гасят.
     *
     * @return void
     */
    public function testRejectAndLeaveLeaveProcessOpen(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $submitted = $this->addCharacter($world->getId(), 'Wait');
        $this->membershipFacade()->submit($gameId, $submitted, $this->ownerUserId);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::MODERATE]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $open = $this->processes()->open($gameId, null, 'character', $characterId);
        self::assertTrue($this->dispatch('game.rejectCharacter', [
            'gameId' => $gameId,
            'characterId' => $submitted,
            'membershipRevision' => 1,
        ])['success']);
        self::assertSame('open', $this->processStatus($open['processId']));
        self::assertTrue($this->dispatch('game.leaveCharacter', [
            'gameId' => $gameId,
            'characterId' => $characterId,
            'membershipRevision' => 2,
        ])['success']);
        self::assertSame('open', $this->processStatus($open['processId']));
    }

    /**
     * Конец одного боя не гасит сессию и чужой бой.
     *
     * @return void
     */
    public function testEndBattleCancelsOnlyThatBattle(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $first = $this->startBattle($gameId, $characterId, 'b1');
        $second = $this->startBattle($gameId, $characterId, 'b2');
        $doomed = $this->processes()->open($gameId, $first, 'character', $characterId);
        $keptFight = $this->processes()->open($gameId, $second, 'character', $characterId);
        $keptSession = $this->processes()->open($gameId, null, 'character', $characterId);
        $resolved = $this->processes()->resolve($this->processes()->open($gameId, $first, 'character', $characterId)['processId']);
        $ended = $this->dispatch('game.endBattle', [
            'gameId' => $gameId,
            'battleId' => $first,
            'idempotencyKey' => 'e1',
            'expectedVersion' => 1,
        ]);
        self::assertTrue($ended['success']);
        $again = $this->dispatch('game.endBattle', [
            'gameId' => $gameId,
            'battleId' => $first,
            'idempotencyKey' => 'e1',
            'expectedVersion' => 1,
        ]);
        self::assertTrue($again['success']);
        self::assertSame('cancelled', $this->processStatus($doomed['processId']));
        self::assertSame('resolved', $this->processStatus($resolved['processId']));
        self::assertSame('open', $this->processStatus($keptFight['processId']));
        self::assertSame('open', $this->processStatus($keptSession['processId']));
        $card = $this->dispatch('game.get', ['id' => $gameId]);
        self::assertTrue($card['data']['sessionRunning']);
        self::assertSame('draft', $card['data']['status']);
        self::assertSame(1, $this->countSessions());
    }

    /**
     * Stop гасит оставшиеся open и сессию снимает.
     *
     * @return void
     */
    public function testStopCancelsRemainingAndDropsSession(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $sheet = $this->characterFacade()->get($characterId)->getSheet();
        $this->setActor($this->ownerUserId, [GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battleId = $this->startBattle($gameId, $characterId, 'b1');
        $session = $this->processes()->open($gameId, null, 'character', $characterId);
        $fight = $this->processes()->open($gameId, $battleId, 'character', $characterId);
        $resolved = $this->processes()->resolve($this->processes()->open($gameId, null, 'character', $characterId)['processId']);
        self::assertTrue($this->dispatch('game.stopSession', ['gameId' => $gameId])['success']);
        self::assertSame('cancelled', $this->processStatus($session['processId']));
        self::assertSame('cancelled', $this->processStatus($fight['processId']));
        self::assertSame('resolved', $this->processStatus($resolved['processId']));
        self::assertCount(3, $this->rows());
        self::assertSame(0, $this->countSessions());
        $card = $this->dispatch('game.get', ['id' => $gameId]);
        self::assertFalse($card['data']['sessionRunning']);
        self::assertSame('draft', $card['data']['status']);
        self::assertSame($sheet, $this->characterFacade()->get($characterId)->getSheet());
        $extra = $this->dispatch('game.stopSession', ['gameId' => $gameId, 'targetStatus' => 'completed']);
        self::assertSame('INVALID_PARAMS', $extra['error']['code']);
        $again = $this->dispatch('game.stopSession', ['gameId' => $gameId]);
        self::assertSame('GAME_INVALID', $again['error']['code']);
    }

    /**
     * Повтор resolve не из open.
     *
     * @return void
     */
    public function testResolveClosedIsInvalid(): void
    {
        $world = $this->worldWithRace();
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $open = $this->processes()->open($gameId, null, 'character', $characterId);
        $this->processes()->resolve($open['processId']);
        $this->expectException(GameInvalidException::class);
        $this->processes()->resolve($open['processId']);
    }

    /**
     * resolve и cancel снимают close_state_codes с листа.
     *
     * @return void
     */
    public function testResolveAndCancelCleanCloseStateCodes(): void
    {
        $world = $this->worldWithCloseStateProcess(true);
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $first = $this->processes()->open($gameId, null, 'character', $characterId);
        $second = $this->processes()->open($gameId, null, 'character', $characterId);
        $this->markProcess($first['processId'], 'elven-trance');
        $this->markProcess($second['processId'], 'elven-trance');

        $this->armTrance($characterId);
        $this->processes()->resolve($first['processId']);
        self::assertSame([], $this->tranceRows($characterId));

        $this->armTrance($characterId);
        $this->processes()->cancel($second['processId']);
        self::assertSame([], $this->tranceRows($characterId));
    }

    /**
     * Конец боя и stop сессии снимают close_state_codes.
     *
     * @return void
     */
    public function testBattleEndAndSessionStopCleanCloseStateCodes(): void
    {
        $world = $this->worldWithCloseStateProcess(true);
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battleId = $this->startBattle($gameId, $characterId, 'b1');
        $fight = $this->processes()->open($gameId, $battleId, 'character', $characterId);
        $this->markProcess($fight['processId'], 'elven-trance');
        $this->armTrance($characterId);
        $ended = $this->dispatch('game.endBattle', [
            'gameId' => $gameId,
            'battleId' => $battleId,
            'idempotencyKey' => 'e1',
            'expectedVersion' => 1,
        ]);
        self::assertTrue($ended['success']);
        self::assertSame([], $this->tranceRows($characterId));

        $session = $this->processes()->open($gameId, null, 'character', $characterId);
        $this->markProcess($session['processId'], 'elven-trance');
        $this->armTrance($characterId);
        self::assertTrue($this->dispatch('game.stopSession', ['gameId' => $gameId])['success']);
        self::assertSame([], $this->tranceRows($characterId));
    }

    /**
     * Шаг с emergency без эффектов не прерывается ни normal, ни emergency.
     *
     * @return void
     */
    public function testEmergencyStepRejectsAbort(): void
    {
        $world = $this->worldWithCloseStateProcess(true);
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battleId = $this->startBattle($gameId, $characterId, 'b1');
        $process = $this->processes()->open($gameId, $battleId, 'character', $characterId);
        $this->markProcess($process['processId'], 'elven-trance', 'only');
        $this->armTrance($characterId);

        foreach (['normal', 'emergency'] as $mode) {
            $aborted = $this->dispatch('game.abortProcess', [
                'gameId' => $gameId,
                'idempotencyKey' => 'a-' . $mode,
                'battleId' => $battleId,
                'expectedBattleVersion' => 1,
                'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
                'mode' => $mode,
            ]);
            self::assertSame('GAME_INVALID', $aborted['error']['code']);
        }

        self::assertSame('open', $this->processStatus($process['processId']));
        self::assertCount(1, $this->tranceRows($characterId));
    }

    /**
     * Обычный шаг завершается и снимает close_state_codes.
     *
     * @return void
     */
    public function testNormalStepAbortRemovesCloseStateCodes(): void
    {
        $world = $this->worldWithCloseStateProcess(true, 'normal');
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battleId = $this->startBattle($gameId, $characterId, 'b1');
        $process = $this->processes()->open($gameId, $battleId, 'character', $characterId);
        $this->markProcess($process['processId'], 'elven-trance', 'only');
        $this->armTrance($characterId);

        $aborted = $this->dispatch('game.abortProcess', [
            'gameId' => $gameId,
            'idempotencyKey' => 'a-normal',
            'battleId' => $battleId,
            'expectedBattleVersion' => 1,
            'expectedSheetVersion' => $this->characterFacade()->get($characterId)->getActualVersion(),
            'mode' => 'normal',
        ]);

        self::assertTrue($aborted['success']);
        self::assertSame('cancelled', $this->processStatus($process['processId']));
        self::assertCount(0, $this->tranceRows($characterId));
    }

    /**
     * Процесс без close_state_codes лист не трогает.
     *
     * @return void
     */
    public function testProcessWithoutCloseStateCodesKeepsSheet(): void
    {
        $world = $this->worldWithCloseStateProcess(false);
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $process = $this->processes()->open($gameId, null, 'character', $characterId);
        $this->markProcess($process['processId'], 'elven-trance');
        $this->armTrance($characterId);

        $this->processes()->resolve($process['processId']);

        self::assertCount(1, $this->tranceRows($characterId));
    }

    /**
     * Действие, обнуляющее лимит ОД, отклоняется до списания.
     *
     * @return void
     */
    public function testActionThatZeroesActionPointsIsRejected(): void
    {
        $world = $this->worldWithSelfZeroAction();
        $gameId = $this->addGame($world->getId());
        $characterId = $this->admit($world->getId(), $gameId, 'Hero');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE, GamePermissionKeys::EDIT_ALL]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'self-zero-battle',
            'participants' => [['type' => 'character', 'id' => $characterId]],
        ]);
        self::assertTrue($battle['success'], json_encode($battle));
        $sheetVersion = $this->characterFacade()->get($characterId)->getActualVersion();

        $result = $this->dispatch('game.runAction', [
            'gameId' => $gameId,
            'battleId' => $battle['data']['battleId'],
            'idempotencyKey' => 'self-zero-action',
            'expectedVersion' => $battle['data']['version'],
            'action' => $this->actionEnvelope([
                'actor' => ['type' => 'character', 'id' => $characterId],
                'actionRuleCode' => 'doom-action',
                'expectedSheetVersion' => $sheetVersion,
                'followUpTargetKey' => null,
            ]),
        ]);

        self::assertSame('GAME_INVALID', $result['error']['code'] ?? null, json_encode($result));
        self::assertStringContainsString('Game action would leave no action points', json_encode($result));
        self::assertSame($sheetVersion, $this->characterFacade()->get($characterId)->getActualVersion());
    }

    /**
     * Мир с действием, которое снижает лимит ОД до нуля.
     *
     * @return RuleSpaceRecord Мир.
     */
    private function worldWithSelfZeroAction(): RuleSpaceRecord
    {
        $world = $this->addWorldWithRevision('razrabotka');
        $this->gameRuleSpaces()->commit($world->getId(), [
            RuleCommitEntry::put('human', new RuleVersionBody('race', 'Human', '', [
                'characteristics' => [[
                    'characteristic_code' => 'strength',
                    'mode' => 'purchased',
                    'base' => ['base' => 3, 'size' => 0],
                    'purchase' => [['cost' => 2, 'value' => ['base' => 4, 'size' => 0]]],
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('action-points', new RuleVersionBody('resource', 'ОД', '', [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'turn_refill' => true,
                'limit' => ['base' => 1, 'adjustments' => []],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('doom', new RuleVersionBody('state', 'Doom', '', [
                'value_type' => 'number',
                'aggregation' => 'set',
                'value_min' => 0,
                'value_max' => 1,
                'effects' => [[
                    'type' => 'resource_limit_modify',
                    'resource_code' => 'action-points',
                    'amount' => -1,
                    'per_unit' => false,
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('doom-action', new RuleVersionBody('ability', 'Doom', '', [
                'type' => 'action',
                'zones' => ['or' => ['kind' => 'automatic']],
                'grants' => [],
                'requirements' => [],
                'action_effects' => [['type' => 'apply_state', 'state_code' => 'doom', 'amount' => 1]],
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'action-points',
                    'amount' => 1,
                ]],
                'parent_ability_code' => null,
            ], [], [], 'needs_work')),
        ]);

        return $world;
    }

    /**
     * Мир с процессом, который снимает trance.
     *
     * @param bool $withCodes Есть ли close_state_codes.
     *
     * @return RuleSpaceRecord Мир.
     */
    private function worldWithCloseStateProcess(bool $withCodes, string $interruptionMode = 'emergency'): RuleSpaceRecord
    {
        $world = $this->addWorldWithRevision('razrabotka');
        $process = [
            'type' => 'process',
            'process' => [
                'start_step_code' => 'only',
                'steps' => [[
                    'code' => 'only',
                    'name' => 'Only',
                    'interruption' => ['mode' => $interruptionMode],
                ]],
            ],
        ];
        if ($withCodes) {
            $process['process']['close_state_codes'] = ['trance'];
        }

        $this->gameRuleSpaces()->commit($world->getId(), [
            RuleCommitEntry::put('human', new RuleVersionBody('race', 'Human', '', [
                'characteristics' => [[
                    'characteristic_code' => 'strength',
                    'mode' => 'purchased',
                    'base' => ['base' => 3, 'size' => 0],
                    'purchase' => [['cost' => 2, 'value' => ['base' => 4, 'size' => 0]]],
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('trance', new RuleVersionBody('state', 'Trance', '', [
                'value_type' => 'number',
                'aggregation' => 'set',
                'value_min' => 0,
                'value_max' => 3,
            ], [], [], 'needs_work')),
            RuleCommitEntry::put(
                'elven-trance',
                new RuleVersionBody('ability', 'Trance', '', $process, [], [], 'needs_work'),
            ),
        ]);

        return $world;
    }

    /**
     * Привязывает карточку процесса к строке.
     *
     * @param int $processId Process.
     * @param string $ruleCode Карточка.
     * @param string|null $stepCode Шаг.
     *
     * @return void
     */
    private function markProcess(int $processId, string $ruleCode, ?string $stepCode = null): void
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $fields = ['process_rule_code' => $ruleCode];
        if ($stepCode !== null) {
            $fields['current_step_code'] = $stepCode;
        }

        $gateway->open(GameProcessTable::class)->records()->update($processId, $fields);
    }

    /**
     * Кладёт trance в лист.
     *
     * @param int $characterId Персонаж.
     *
     * @return void
     */
    private function armTrance(int $characterId): void
    {
        $record = $this->characterFacade()->get($characterId);
        $sheet = $record->getSheet();
        $sheet['states'] = [['stateRuleCode' => 'trance', 'value' => 2, 'id' => 1]];
        $this->characterFacade()->replacePayload(
            $characterId,
            $record->getChoices(),
            $sheet,
            $record->getActualVersion(),
        );
    }

    /**
     * Строки trance листа.
     *
     * @param int $characterId Персонаж.
     *
     * @return list<array<string, mixed>> Строки.
     */
    private function tranceRows(int $characterId): array
    {
        $states = $this->characterFacade()->get($characterId)->getSheet()['states'] ?? [];
        if (!is_array($states)) {
            return [];
        }

        return array_values(array_filter(
            $states,
            static fn (mixed $row): bool => is_array($row) && ($row['stateRuleCode'] ?? null) === 'trance',
        ));
    }

    /**
     * Порт process.
     *
     * @return IGameProcesses Фасад.
     */
    private function processes(): IGameProcesses
    {
        $processes = $this->gameApplication()->getLocator()->get(IGameContainer::class)->get(IGameProcesses::class);
        self::assertInstanceOf(IGameProcesses::class, $processes);

        return $processes;
    }

    /**
     * Старт боя.
     *
     * @param int $gameId Игра.
     * @param int $characterId Персонаж.
     * @param string $key Ключ.
     *
     * @return int battleId.
     */
    private function startBattle(int $gameId, int $characterId, string $key): int
    {
        $started = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => $key,
            'participants' => [['type' => 'character', 'id' => $characterId]],
        ]);
        self::assertTrue($started['success']);

        return $started['data']['battleId'];
    }

    /**
     * Статус строки.
     *
     * @param int $processId Process.
     *
     * @return string Статус.
     */
    private function processStatus(int $processId): string
    {
        foreach ($this->rows() as $row) {
            if ($row['id'] === $processId) {
                self::assertIsString($row['status']);

                return $row['status'];
            }
        }

        self::fail('process missing');
    }

    /**
     * Строки process.
     *
     * @return list<array<string, mixed>> Строки.
     */
    private function rows(): array
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);
        $result = $gateway->open(GameProcessTable::class)->records()->getList(new ListQuery(
            null,
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ));

        return $result->rows();
    }

    /**
     * Число сессий.
     *
     * @return int Число.
     */
    private function countSessions(): int
    {
        $gateway = $this->smartTableGateway;
        self::assertInstanceOf(ISmartTableGateway::class, $gateway);

        return count($gateway->open(GameSessionTable::class)->records()->getList(new ListQuery(
            null,
            ['id' => 'ASC'],
            ListQuery::MAX_LIMIT,
            0,
            false,
            null,
        ))->rows());
    }

    /**
     * Мир с расой.
     *
     * @return RuleSpaceRecord Мир.
     */
    private function worldWithRace(): RuleSpaceRecord
    {
        $world = $this->addWorldWithRevision('razrabotka');
        $this->gameRuleSpaces()->commit($world->getId(), [
            RuleCommitEntry::put('human', new RuleVersionBody('race', 'Human', '', [
                'characteristics' => [[
                    'characteristic_code' => 'strength',
                    'mode' => 'purchased',
                    'base' => ['base' => 3, 'size' => 0],
                    'purchase' => [['cost' => 2, 'value' => ['base' => 4, 'size' => 0]]],
                ]],
            ], [], [], 'needs_work')),
        ]);

        return $world;
    }

    /**
     * Допущенный active.
     *
     * @param int $spaceId Мир.
     * @param int $gameId Игра.
     * @param string $name Имя.
     *
     * @return int Персонаж.
     */
    private function admit(int $spaceId, int $gameId, string $name): int
    {
        $characterId = $this->addCharacter($spaceId, $name);
        $this->characterFacade()->replaceMigrated($characterId, $name, true, $this->storedChoices($name), [], 2, 1);
        $this->membershipFacade()->submit($gameId, $characterId, $this->ownerUserId);
        $this->membershipFacade()->approve($gameId, $characterId, 2, 1);

        return $characterId;
    }

    /**
     * Черновик.
     *
     * @param int $spaceId Мир.
     *
     * @return int Игра.
     */
    private function addGame(int $spaceId): int
    {
        return $this->gameFacade()->add(NewGame::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'name' => 'Tale',
            'status' => 'draft',
            'visibility' => 'all',
            'joinPolicy' => 'anyone',
            'spaceId' => $spaceId,
            'rulesRevision' => 2,
            'osPointsLimit' => null,
            'olPointsLimit' => null,
            'orPointsLimit' => null,
            'moneyLimit' => null,
        ]));
    }

    /**
     * Персонаж.
     *
     * @param int $spaceId Мир.
     * @param string $name Имя.
     *
     * @return int Id.
     */
    private function addCharacter(int $spaceId, string $name): int
    {
        return $this->characterFacade()->add(NewCharacter::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'spaceId' => $spaceId,
            'rulesRevision' => 1,
            'name' => $name,
            'choices' => ['race' => 'human'],
            'sheet' => ['hp' => 1],
            'visibilityFields' => [],
            'active' => true,
        ]));
    }

    /**
     * Выборы листа.
     *
     * @param string $name Имя.
     *
     * @return array<string, mixed> choices.
     */
    private function storedChoices(string $name): array
    {
        return [
            'name' => $name,
            'raceCode' => 'human',
            'abilities' => [],
            'inventory' => [],
            'characteristicPurchases' => [['characteristicCode' => 'strength', 'cost' => 2]],
            'customRules' => [],
            'active' => true,
        ];
    }

    /**
     * Актор HTTP.
     *
     * @param int $userId Учётка.
     * @param array<int, string> $permissionKeys Ключи.
     *
     * @return void
     */
    private function setActor(int $userId, array $permissionKeys): void
    {
        self::assertInstanceOf(IRequestContext::class, $this->requestContext);
        $this->requestContext->setActor(new RequestActor($userId, $permissionKeys, false));
    }

    /**
     * Action.
     *
     * @param string $action Код.
     * @param mixed $payload Тело.
     *
     * @return array<string, mixed> Конверт.
     */
    private function dispatch(string $action, mixed $payload): array
    {
        return $this->gameApplication()->dispatch($action, $payload)->toArray();
    }
}
