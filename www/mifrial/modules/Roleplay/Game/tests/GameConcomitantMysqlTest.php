<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Container\IKernelContainer;
use Mifrial\Core\Kernel\Interface\Http\IRequestContext;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Character\Dto\NewCharacter;
use Mifrial\Roleplay\Game\Dto\NewGame;
use Mifrial\Roleplay\Game\Service\GamePermissionKeys;
use Mifrial\Roleplay\Game\Table\GameBattleTable;
use Mifrial\Roleplay\Mechanic\Exception\MechanicInvalidException;
use Mifrial\Roleplay\Mechanic\Interface\Container\IMechanicContainer;
use Mifrial\Roleplay\Mechanic\Interface\Service\IMechanics;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceRecord;
use PHPUnit\Framework\TestCase;

/**
 * G4a: объявление сопутствующего действия, кредит ОД, завершение и откат.
 */
final class GameConcomitantMysqlTest extends TestCase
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
     * Объявление не тратит ОД; удар 2 ОД завершает Даргран и включает откат.
     *
     * @return void
     */
    public function testDeclareCreditCompleteAndCooldown(): void
    {
        $scene = $this->scene();
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $declared = $this->action($scene, 'declare-blood', [
            'actionRuleCode' => 'dragon-blood',
            'stateParameters' => ['lineage' => ['codes' => ['lineage-strength']]],
        ]);
        self::assertTrue($declared['success'], json_encode($declared));
        self::assertSame(0, $declared['data']['spent']);
        self::assertSame(4, $this->apOf($scene['hero']));
        self::assertSame('dragon-blood', $declared['data']['concomitant']['declared'] ?? null);
        self::assertSame('dragon-blood', $declared['data']['concomitant']['riders'][0]['actionCode'] ?? null);
        self::assertSame(2, $declared['data']['concomitant']['riders'][0]['required'] ?? null);
        self::assertSame(0, $declared['data']['concomitant']['riders'][0]['progress'] ?? null);

        $swung = $this->action($scene, 'swing', ['actionRuleCode' => 'swing']);
        self::assertTrue($swung['success'], json_encode($swung));
        self::assertSame(2, $swung['data']['spent']);
        self::assertSame(2, $this->apOf($scene['hero']));

        $states = $this->statesOf($scene['hero']);
        $lineage = $this->stateRow($states, 'lineage');
        self::assertNotNull($lineage, json_encode($states));
        self::assertSame(
            ['codes' => ['lineage-strength'], 'duration' => 2],
            $lineage['parameters'] ?? null,
        );
        $cooldown = $this->stateRow($states, 'lineage-cooldown');
        self::assertNotNull($cooldown, json_encode($states));
        self::assertSame(['duration' => 6000], $cooldown['parameters'] ?? null);

        $progress = $this->battleRow($scene['battleId'])['action_progress'] ?? [];
        self::assertSame([], $progress);

        $again = $this->action($scene, 'again', [
            'actionRuleCode' => 'dragon-blood',
            'stateParameters' => ['lineage' => ['codes' => ['lineage-strength']]],
        ]);
        self::assertFalse($again['success'], json_encode($again));
    }

    /**
     * Ожидание в конце хода кредитует попутчиков и завершает Даргран.
     *
     * @return void
     */
    public function testEndTurnWaitCreditsAndCompletes(): void
    {
        $scene = $this->scene();
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $declared = $this->action($scene, 'declare-wait', [
            'actionRuleCode' => 'dragon-blood',
            'stateParameters' => ['lineage' => ['codes' => ['lineage-strength']]],
        ]);
        self::assertTrue($declared['success'], json_encode($declared));
        self::assertSame(0, $declared['data']['concomitant']['riders'][0]['progress'] ?? null);

        $battle = $this->battleRow($scene['battleId']);
        $ended = $this->dispatch('game.endTurn', [
            'gameId' => $scene['gameId'],
            'idempotencyKey' => 'wait-credit',
            'battleId' => $scene['battleId'],
            'expectedBattleVersion' => $battle['state_version'],
            'expectedSheetVersion' => $this->characterFacade()->get($scene['hero'])->getActualVersion(),
        ]);
        self::assertTrue($ended['success'], json_encode($ended));

        $states = $this->statesOf($scene['hero']);
        $lineage = $this->stateRow($states, 'lineage');
        self::assertNotNull($lineage, json_encode($states));
        self::assertSame(['codes' => ['lineage-strength'], 'duration' => 2], $lineage['parameters'] ?? null);
        self::assertSame([], $this->battleRow($scene['battleId'])['action_progress'] ?? []);
    }

    /**
     * Отмена снимает попутчика и позволяет объявить его снова.
     *
     * @return void
     */
    public function testCancelRemovesRider(): void
    {
        $scene = $this->scene();
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $declared = $this->action($scene, 'declare-cancel', [
            'actionRuleCode' => 'dragon-blood',
            'stateParameters' => ['lineage' => ['codes' => ['lineage-strength']]],
        ]);
        self::assertTrue($declared['success'], json_encode($declared));

        $battle = $this->battleRow($scene['battleId']);
        $cancelled = $this->dispatch('game.cancelConcomitant', [
            'gameId' => $scene['gameId'],
            'idempotencyKey' => 'cancel-rider',
            'battleId' => $scene['battleId'],
            'expectedBattleVersion' => $battle['state_version'],
            'actor' => ['type' => 'character', 'id' => $scene['hero']],
            'actionCode' => 'dragon-blood',
        ]);
        self::assertTrue($cancelled['success'], json_encode($cancelled));
        self::assertSame([], $this->battleRow($scene['battleId'])['action_progress'] ?? []);

        $again = $this->action($scene, 'declare-again', [
            'actionRuleCode' => 'dragon-blood',
            'stateParameters' => ['lineage' => ['codes' => ['lineage-strength']]],
        ]);
        self::assertTrue($again['success'], json_encode($again));
    }

    /**
     * Без выбранного кода объявление отвергается.
     *
     * @return void
     */
    public function testChoiceIsRequired(): void
    {
        $scene = $this->scene();
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $declared = $this->action($scene, 'no-codes', [
            'actionRuleCode' => 'dragon-blood',
            'stateParameters' => ['lineage' => ['codes' => []]],
        ]);
        self::assertFalse($declared['success'], json_encode($declared));
    }

    /**
     * Проекция попутчиков в составе боя и потолок выбора из автоматической ссылки.
     *
     * @return void
     */
    public function testProjectionAndAutomaticChoiceCap(): void
    {
        $scene = $this->scene(true);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $declared = $this->action($scene, 'declare-two', [
            'actionRuleCode' => 'dragon-blood',
            'stateParameters' => ['lineage' => ['codes' => ['lineage-strength', 'lineage-agility']]],
        ]);
        self::assertTrue($declared['success'], json_encode($declared));
        self::assertSame(
            ['lineage-strength', 'lineage-agility'],
            $declared['data']['concomitant']['riders'][0]['codes'] ?? null,
        );

        $turn = $this->action($scene, 'declare-turn', ['actionRuleCode' => 'blood-turn']);
        self::assertTrue($turn['success'], json_encode($turn));

        $sheets = $this->dispatch('game.getBattleSheets', [
            'gameId' => $scene['gameId'],
            'battleId' => $scene['battleId'],
        ]);
        self::assertTrue($sheets['success'], json_encode($sheets));
        $riders = $sheets['data']['concomitant']['character:' . $scene['hero']]['riders'] ?? null;
        self::assertIsArray($riders, json_encode($sheets));
        $byCode = [];
        foreach ($riders as $rider) {
            self::assertIsArray($rider);
            $byCode[(string) ($rider['actionCode'] ?? '')] = $rider;
        }
        self::assertSame(0, $byCode['dragon-blood']['progress'] ?? null);
        self::assertSame(2, $byCode['dragon-blood']['required'] ?? null);
        self::assertSame(['lineage-strength', 'lineage-agility'], $byCode['dragon-blood']['codes'] ?? null);
        self::assertSame('turn', $byCode['blood-turn']['kind'] ?? null);
        self::assertSame(4, $byCode['blood-turn']['required'] ?? null);

        $swung = $this->action($scene, 'one', ['actionRuleCode' => 'swing-one']);
        self::assertTrue($swung['success'], json_encode($swung));

        $sheets = $this->dispatch('game.getBattleSheets', [
            'gameId' => $scene['gameId'],
            'battleId' => $scene['battleId'],
        ]);
        $riders = $sheets['data']['concomitant']['character:' . $scene['hero']]['riders'] ?? null;
        self::assertIsArray($riders, json_encode($sheets));
        $byCode = [];
        foreach ($riders as $rider) {
            self::assertIsArray($rider);
            $byCode[(string) ($rider['actionCode'] ?? '')] = $rider;
        }
        self::assertSame(1, $byCode['dragon-blood']['progress'] ?? null);
        self::assertSame(1, $byCode['blood-turn']['progress'] ?? null);

        $swung = $this->action($scene, 'two', ['actionRuleCode' => 'swing-one']);
        self::assertTrue($swung['success'], json_encode($swung));

        $sheets = $this->dispatch('game.getBattleSheets', [
            'gameId' => $scene['gameId'],
            'battleId' => $scene['battleId'],
        ]);
        $riders = $sheets['data']['concomitant']['character:' . $scene['hero']]['riders'] ?? null;
        self::assertIsArray($riders, json_encode($sheets));
        self::assertCount(1, $riders);
        self::assertSame('blood-turn', $riders[0]['actionCode'] ?? null);
        self::assertSame(2, $riders[0]['progress'] ?? null);
    }

    /**
     * Гранты родословной поднимают x до 2 и ограничивают каталог доступом.
     *
     * @return void
     */
    public function testLineageGrantsRaiseCapAndRestrictCodes(): void
    {
        $scene = $this->scene(false, true);
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        $denied = $this->action($scene, 'outside-access', [
            'actionRuleCode' => 'dragon-blood',
            'stateParameters' => ['lineage' => ['codes' => ['lineage-strength', 'lineage-forbidden']]],
        ]);
        self::assertFalse($denied['success'], json_encode($denied));

        $declared = $this->action($scene, 'granted-two', [
            'actionRuleCode' => 'dragon-blood',
            'stateParameters' => ['lineage' => ['codes' => ['lineage-strength', 'lineage-agility']]],
        ]);
        self::assertTrue($declared['success'], json_encode($declared));
        self::assertSame(
            ['lineage-strength', 'lineage-agility'],
            $declared['data']['concomitant']['riders'][0]['codes'] ?? null,
        );
    }

    /**
     * Бой с одним героем и его лист.
     *
     * @param bool $twoCodes Два кода каталога и автоматический `x = 2`.
     * @param bool $arghat Гранты родословной аргхата: доступ к каталогу и `x = 2`.
     *
     * @return array{gameId: int, battleId: int, hero: int} Сцена.
     */
    private function scene(bool $twoCodes = false, bool $arghat = false): array
    {
        $world = $this->world($twoCodes, $arghat);
        $gameId = $this->addGame($world->getId());
        $hero = $this->admit($world->getId(), $gameId, 'Hero');
        $this->setActor($this->ownerUserId, [GamePermissionKeys::CREATE]);
        self::assertTrue($this->dispatch('game.startSession', ['gameId' => $gameId])['success']);
        $battle = $this->dispatch('game.startBattle', [
            'gameId' => $gameId,
            'idempotencyKey' => 'battle-' . $hero,
            'participants' => [['type' => 'character', 'id' => $hero]],
        ]);
        self::assertTrue($battle['success'], json_encode($battle));
        $rolled = $this->dispatch('game.rollInitiative', [
            'gameId' => $gameId,
            'battleId' => $battle['data']['battleId'],
            'idempotencyKey' => 'roll-' . $hero,
            'expectedVersion' => 1,
        ]);
        self::assertTrue($rolled['success'], json_encode($rolled));

        return ['gameId' => $gameId, 'battleId' => $battle['data']['battleId'], 'hero' => $hero];
    }

    /**
     * Действие героя.
     *
     * @param array{gameId: int, battleId: int, hero: int} $scene Сцена.
     * @param string $key Ключ.
     * @param array<string, mixed> $body Тело.
     *
     * @return array<string, mixed> Ответ.
     */
    private function action(array $scene, string $key, array $body): array
    {
        return $this->dispatch('game.runAction', [
            'gameId' => $scene['gameId'],
            'battleId' => $scene['battleId'],
            'idempotencyKey' => $key,
            'expectedVersion' => $this->battleRow($scene['battleId'])['state_version'],
            'action' => $this->actionEnvelope($body + [
                'actor' => ['type' => 'character', 'id' => $scene['hero']],
                'expectedSheetVersion' => $this->characterFacade()->get($scene['hero'])->getActualVersion(),
                'followUpTargetKey' => null,
            ]),
        ]);
    }

    /**
     * Мир с состоянием, откатом и сопутствующим действием.
     *
     * @param bool $twoCodes Два кода каталога и автоматический `x = 2`.
     * @param bool $arghat Гранты родословной аргхата: доступ к каталогу и `x = 2`.
     *
     * @return RuleSpaceRecord Мир.
     */
    private function world(bool $twoCodes = false, bool $arghat = false): RuleSpaceRecord
    {
        $twoCodes = $twoCodes || $arghat;
        $mechanics = $this->gameApplication()->getLocator()->get(IMechanicContainer::class)->get(IMechanics::class);
        self::assertInstanceOf(IMechanics::class, $mechanics);
        $rollId = $this->mechanicId($mechanics, 'plain_roll');
        $world = $this->addWorldWithRevision('blood-' . substr(uniqid('', true), -8));
        $catalog = [
            'lineage-strength' => [[
                'type' => 'characteristic_modify',
                'characteristic_code' => 'strength',
                'amount' => 3,
            ]],
        ];
        if ($twoCodes) {
            $catalog['lineage-agility'] = [[
                'type' => 'characteristic_modify',
                'characteristic_code' => 'stamina',
                'amount' => 3,
            ]];
        }
        if ($arghat) {
            $catalog['lineage-forbidden'] = [[
                'type' => 'characteristic_modify',
                'characteristic_code' => 'stamina',
                'amount' => 1,
            ]];
        }

        $abilities = [];
        if ($arghat) {
            $abilities = [[
                'ability_code' => 'dragon-blood',
                'automatic' => true,
                'parameters' => ['x' => ['base' => 1, 'size' => 0]],
            ], [
                'ability_code' => 'dragon-blood-arghat',
                'automatic' => true,
            ]];
        } elseif ($twoCodes) {
            $abilities = [[
                'ability_code' => 'dragon-blood',
                'automatic' => true,
                'parameters' => ['x' => ['base' => 2, 'size' => 0]],
            ]];
        }

        $rules = [
            RuleCommitEntry::put('human', new RuleVersionBody('race', 'Human', '', [
                'characteristics' => [[
                    'characteristic_code' => 'strength',
                    'mode' => 'purchased',
                    'base' => ['base' => 3, 'size' => 0],
                    'purchase' => [],
                ], [
                    'characteristic_code' => 'stamina',
                    'mode' => 'purchased',
                    'base' => ['base' => 4, 'size' => 0],
                    'purchase' => [],
                ]],
                'abilities' => $abilities,
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('strength', new RuleVersionBody('characteristic', 'Strength', '', [], [], [], 'needs_work')),
            RuleCommitEntry::put('stamina', new RuleVersionBody('characteristic', 'Stamina', '', [], [], [], 'needs_work')),
            RuleCommitEntry::put('action-points', new RuleVersionBody('resource', 'ОД', '', [
                'is_dimensional' => false,
                'auto_add' => true,
                'check_token' => false,
                'turn_refill' => true,
                'limit' => ['base' => 4, 'adjustments' => []],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('roll', new RuleVersionBody('simple', 'Roll', '', [], [], [[
                'mechanic_id' => $rollId,
                'mechanic_payload' => ['type' => 'roll', 'data' => ['diceCount' => 1, 'dieFaces' => 1]],
            ]], 'needs_work')),
            RuleCommitEntry::put('initiative', new RuleVersionBody('check', 'Initiative', '', [
                'allow_characteristic_override' => false,
                'allowed_modes' => 'both',
                'ordinary_root' => true,
                'concentration_token' => false,
                'willpower' => false,
                'unstable_check' => false,
                'hit_check' => false,
                'initiative' => true,
                'difficulty_input' => ['kind' => 'none', 'state_code' => ''],
            ], [], [[
                'mechanic_id' => $rollId,
                'mechanic_payload' => ['type' => 'roll', 'data' => ['diceCount' => 1, 'dieFaces' => 1]],
            ]], 'needs_work')),
            RuleCommitEntry::put('lineage', new RuleVersionBody('state', 'Даргран Блют', '', [
                'value_type' => 'flag',
                'aggregation' => 'max',
                'effects' => [],
                'effects_by_code' => $catalog,
                'parameters' => [
                    ['code' => 'codes', 'type' => 'code', 'max_choices' => $twoCodes ? 2 : 1, 'default' => []],
                    ['code' => 'duration', 'type' => 'duration', 'default' => 2],
                ],
                'ticks' => [],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('lineage-cooldown', new RuleVersionBody('state', 'Откат', '', [
                'value_type' => 'flag',
                'aggregation' => 'max',
                'effects' => [],
                'parameters' => [['code' => 'duration', 'type' => 'duration', 'default' => 6000]],
                'ticks' => [],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('swing', new RuleVersionBody('ability', 'Swing', '', [
                'type' => 'action',
                'action_components' => [['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 2]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('swing-one', new RuleVersionBody('ability', 'Swing one', '', [
                'type' => 'action',
                'action_components' => [['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 1]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('wait', new RuleVersionBody('ability', 'Ожидание', '', [
                'type' => 'action',
                'combat_action' => 'wait',
                'zones' => ['or' => ['kind' => 'automatic']],
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'action-points',
                    'amount' => 4,
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('blood-turn', new RuleVersionBody('ability', 'Даргран ход', '', [
                'type' => 'action',
                'concomitant' => true,
                'action_components' => [[
                    'type' => 'resource',
                    'resource_code' => 'action-points',
                    'amount' => ['type' => 'turn', 'count' => 1],
                ]],
                'action_effects' => [[
                    'type' => 'apply_state',
                    'state_code' => 'lineage-cooldown',
                ]],
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('dragon-blood', new RuleVersionBody('ability', 'Даргран Блют', '', [
                'type' => 'action',
                'concomitant' => true,
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [['type' => 'state_absent', 'state_code' => 'lineage-cooldown']],
                ]],
                'parameters' => [
                    [
                        'code' => 'x',
                        'label' => 'X',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 1,
                        'min' => 1,
                        'max' => 2,
                    ],
                    [
                        'code' => 'n',
                        'label' => 'N',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 2,
                        'min' => 1,
                    ],
                    [
                        'code' => 't',
                        'label' => 'T',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 6000,
                        'min' => 0,
                    ],
                ],
                'action_components' => [['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 2]],
                'action_effects' => [
                    [
                        'type' => 'apply_state',
                        'state_code' => 'lineage',
                        'parameter_map' => ['duration' => 'n'],
                        'choices' => ['codes' => 'x'],
                    ],
                    [
                        'type' => 'apply_state',
                        'state_code' => 'lineage-cooldown',
                        'parameter_map' => ['duration' => 't'],
                    ],
                ],
            ], [], [], 'needs_work')),
        ];
        if ($arghat) {
            $rules[] = RuleCommitEntry::put('dragon-blood-arghat', new RuleVersionBody(
                'ability',
                'Даргран Блют: аргхат',
                '',
                [
                    'type' => 'trait',
                    'zones' => [],
                    'requirements' => [],
                    'grants' => [[
                        'level' => 1,
                        'grants' => [[
                            'type' => 'lineage_access',
                            'codes' => ['lineage-strength', 'lineage-agility'],
                            'permanent' => true,
                        ], [
                            'type' => 'lineage_modify',
                            'x' => 2,
                            'n' => 2,
                            't' => 6000,
                            'permanent' => true,
                        ]],
                    ]],
                    'parent_ability_code' => null,
                ],
                [],
                [],
                'needs_work',
            ));
        }

        $this->worldRevision = $this->gameRuleSpaces()->commit($world->getId(), $rules)->getRevision();

        return $world;
    }

    /**
     * Игра на ревизии мира.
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
            'rulesRevision' => $this->worldRevision,
            'osPointsLimit' => null,
            'olPointsLimit' => null,
            'orPointsLimit' => null,
            'moneyLimit' => null,
        ]));
    }

    /**
     * Допущенный герой.
     *
     * @param int $spaceId Мир.
     * @param int $gameId Игра.
     * @param string $name Имя.
     *
     * @return int Персонаж.
     */
    private function admit(int $spaceId, int $gameId, string $name): int
    {
        $characterId = $this->characterFacade()->add(NewCharacter::fromNormalized([
            'ownerUserId' => $this->ownerUserId,
            'spaceId' => $spaceId,
            'rulesRevision' => $this->worldRevision,
            'name' => $name,
            'choices' => ['race' => 'human'],
            'sheet' => ['hp' => 1],
            'visibilityFields' => [],
            'active' => true,
        ]));
        $this->characterFacade()->replaceMigrated(
            $characterId,
            $name,
            true,
            [
                'name' => $name,
                'raceCode' => 'human',
                'abilities' => [
                    ['ruleCode' => 'dragon-blood', 'level' => 1],
                    ['ruleCode' => 'swing', 'level' => 1],
                    ['ruleCode' => 'swing-one', 'level' => 1],
                    ['ruleCode' => 'blood-turn', 'level' => 1],
                ],
                'inventory' => [],
                'characteristicPurchases' => [],
                'customRules' => [],
                'limits' => [],
                'money' => 0,
                'active' => true,
            ],
            [
                'abilityLevels' => ['dragon-blood' => 1, 'swing' => 1, 'swing-one' => 1, 'blood-turn' => 1],
                'resources' => [['ruleCode' => 'action-points', 'current' => 4]],
                'characteristicPurchases' => [
                    ['characteristicCode' => 'strength', 'value' => ['base' => 3, 'size' => 0]],
                    ['characteristicCode' => 'stamina', 'value' => ['base' => 4, 'size' => 0]],
                ],
            ],
            $this->worldRevision,
            1,
        );
        $this->membershipFacade()->submit($gameId, $characterId, $this->ownerUserId);
        $this->membershipFacade()->approve($gameId, $characterId, $this->worldRevision, 1);

        return $characterId;
    }

    /**
     * Текущие ОД героя.
     *
     * @param int $characterId Герой.
     *
     * @return int ОД.
     */
    private function apOf(int $characterId): int
    {
        foreach ($this->characterFacade()->get($characterId)->getSheet()['resources'] as $row) {
            if (is_array($row) && ($row['ruleCode'] ?? null) === 'action-points') {
                return is_int($row['current'] ?? null) ? $row['current'] : 0;
            }
        }

        return 0;
    }

    /**
     * Строки состояний листа.
     *
     * @param int $characterId Герой.
     *
     * @return array<int, mixed> Строки.
     */
    private function statesOf(int $characterId): array
    {
        $states = $this->characterFacade()->get($characterId)->getSheet()['states'] ?? [];

        return is_array($states) ? $states : [];
    }

    /**
     * Строка состояния по коду.
     *
     * @param array<int, mixed> $states Строки.
     * @param string $code Код.
     *
     * @return array<string, mixed>|null Строка.
     */
    private function stateRow(array $states, string $code): ?array
    {
        foreach ($states as $row) {
            if (is_array($row) && ($row['stateRuleCode'] ?? null) === $code) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Строка боя.
     *
     * @param int $battleId Бой.
     *
     * @return array<string, mixed> Поля.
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
     * Актёр запроса.
     *
     * @param int $userId Пользователь.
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
     * Мechanic id по коду.
     *
     * @param IMechanics $mechanics Механики.
     * @param string $code Код.
     *
     * @return int Id.
     */
    private function mechanicId(IMechanics $mechanics, string $code): int
    {
        try {
            return $mechanics->add($code, $code, '', '1.0.0');
        } catch (MechanicInvalidException) {
            return $mechanics->getByCodeVersion($code, '1.0.0')->getId();
        }
    }

    /**
     * Диспетчер приложения.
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
