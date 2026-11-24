<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Tests;

use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Interface\Service\IRules;
use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceSpecRejectedException;
use Mifrial\Roleplay\RuleSpace\Service\RuleRevisionSpecGuard;
use PHPUnit\Framework\TestCase;

/**
 * Отказ публикации при битой spec put.
 */
final class RuleRevisionSpecGuardTest extends TestCase
{
    /**
     * Scalar-параметр парой не публикуется.
     *
     * @return void
     */
    public function testBrokenPutSpecRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('innate-strength', new RuleVersionBody(
                    'ability',
                    'Врождённая Сила',
                    '',
                    [
                        'type' => 'trait',
                        'parameters' => [[
                            'code' => 'x',
                            'label' => 'X',
                            'kind' => 'scalar',
                            'resolution' => 'purchase',
                            'default' => ['base' => 0, 'size' => 0],
                        ]],
                    ],
                    [],
                    [],
                    'needs_work',
                )),
            ], null);
            self::fail('broken spec must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertSame('RULESPACE_INVALID', $exception->getErrorCode());
            self::assertSame('innate-strength', $exception->getErrorDetails()['problems'][0]['ruleCode']);
            self::assertSame(['spec.default'], $exception->getErrorDetails()['problems'][0]['messages']);
        }
    }

    /**
     * Ссылка прироста на отсутствующую проверку не публикуется.
     *
     * @return void
     */
    public function testMissingIncreaseCheckRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('unstable', new RuleVersionBody('state', 'Unstable', '', [
                    'value_type' => 'number',
                    'aggregation' => 'sum',
                    'increase_check_code' => 'check-unstable',
                ], [], [], 'needs_work')),
            ], null);
            self::fail('missing increase check must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertSame('unstable', $exception->getErrorDetails()['problems'][0]['ruleCode']);
            self::assertSame(
                ['state.increase_check_code: проверка «check-unstable» не найдена'],
                $exception->getErrorDetails()['problems'][0]['messages'],
            );
        }
    }

    /**
     * Проверка прироста обязана брать сложность из этого состояния.
     *
     * @return void
     */
    public function testIncreaseCheckDifficultyRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('unstable', new RuleVersionBody('state', 'Unstable', '', [
                    'value_type' => 'number',
                    'aggregation' => 'sum',
                    'increase_check_code' => 'check-unstable',
                ], [], [], 'needs_work')),
                RuleCommitEntry::put('check-unstable', new RuleVersionBody('check', 'Check', '', [
                    'difficulty_input' => ['kind' => 'ask'],
                ], [], [], 'needs_work')),
            ], null);
            self::fail('foreign increase check difficulty must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertSame('unstable', $exception->getErrorDetails()['problems'][0]['ruleCode']);
            self::assertContains(
                'state.increase_check_code: проверка «check-unstable» должна брать сложность из состояния «unstable»',
                $exception->getErrorDetails()['problems'][0]['messages'],
            );
        }
    }

    /**
     * Исход проверки на отсутствующее состояние не публикуется.
     *
     * @return void
     */
    public function testMissingOutcomeStateRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('check-unstable', new RuleVersionBody('check', 'Check', '', [
                    'difficulty_input' => ['kind' => 'ask'],
                    'outcomes' => [['max_rating' => 0, 'state_rule_code' => 'missing']],
                ], [], [], 'needs_work')),
            ], null);
            self::fail('missing outcome state must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertSame('check-unstable', $exception->getErrorDetails()['problems'][0]['ruleCode']);
            self::assertSame(
                ['check.outcomes: состояние «missing» не найдено'],
                $exception->getErrorDetails()['problems'][0]['messages'],
            );
        }
    }

    /**
     * Связка прироста с живыми ссылками публикуется.
     *
     * @return void
     */
    public function testIncreaseCheckWithLiveReferencesPasses(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        $guard->assertEntries(1, [
            RuleCommitEntry::put('unstable', new RuleVersionBody('state', 'Unstable', '', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'increase_check_code' => 'check-unstable',
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('lying', new RuleVersionBody('state', 'Lying', '', [
                'value_type' => 'flag',
                'aggregation' => 'max',
            ], [], [], 'needs_work')),
            RuleCommitEntry::put('check-unstable', new RuleVersionBody('check', 'Check', '', [
                'difficulty_input' => ['kind' => 'from_state', 'state_code' => 'unstable'],
                'roll_pool' => ['dice_count' => 3],
                'outcomes' => [['max_rating' => 0, 'state_rule_code' => 'lying']],
            ], [], [], 'needs_work')),
        ], null);

        self::assertTrue(true);
    }

    /**
     * Броня со скалярным resistance_slots не публикуется.
     *
     * @return void
     */
    public function testBrokenItemArmorSpecRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('junk', new RuleVersionBody(
                    'item',
                    'Junk',
                    '',
                    [
                        'category' => 'armor',
                        'armor' => ['resistance_slots' => 'nope'],
                    ],
                    [],
                    [],
                    'needs_work',
                )),
            ], null);
            self::fail('broken item spec must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertSame('RULESPACE_INVALID', $exception->getErrorCode());
            self::assertSame('junk', $exception->getErrorDetails()['problems'][0]['ruleCode']);
            self::assertSame(['spec.resistance_slots'], $exception->getErrorDetails()['problems'][0]['messages']);
        }
    }

    /**
     * Неизвестное поле спеки способности не публикуется.
     *
     * @return void
     */
    public function testUnknownAbilityFieldRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('junk', new RuleVersionBody(
                    'ability',
                    'Junk',
                    '',
                    [
                        'type' => 'skill',
                        'totally_unknown_field' => true,
                        'zones' => [],
                        'requirements' => [],
                        'grants' => [],
                        'parent_ability_code' => null,
                    ],
                    [],
                    [],
                    'needs_work',
                )),
            ], null);
            self::fail('unknown ability field must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertSame(
                ['spec.unsupported_field.totally_unknown_field'],
                $exception->getErrorDetails()['problems'][0]['messages'],
            );
        }
    }

    /**
     * Действие без оплаты ходового ресурса не публикуется.
     *
     * @return void
     */
    public function testZeroActionPointCostRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, $this->abilityEntries([
                'type' => 'action',
                'action_components' => [
                    ['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 0],
                ],
                'zones' => [],
                'requirements' => [],
                'grants' => [],
                'parent_ability_code' => null,
            ]), null);
            self::fail('zero action point cost must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertSame('strike', $exception->getErrorDetails()['problems'][0]['ruleCode']);
            self::assertSame(['spec.action_points_cost'], $exception->getErrorDetails()['problems'][0]['messages']);
        }
    }

    /**
     * Поля механик из общего манифеста проходят проверку.
     *
     * @return void
     */
    public function testManifestAbilityFieldsAreAccepted(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, $this->abilityEntries([
                'type' => 'action',
                'action_components' => [
                    ['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 3],
                ],
                'maneuver' => [
                    'trigger' => 'strike',
                    'window' => 'after_defense_before_check',
                    'attack' => 'auto_fail',
                    'check' => [
                        'attacker' => [['check' => 'deception', 'characteristic' => 'communication']],
                        'target' => [['check' => 'check-attention', 'characteristic' => 'attention']],
                    ],
                    'outcome' => [
                        'on_target_passed' => 'may_ignore',
                        'on_target_failed' => [[
                            'kind' => 'advantage',
                            'value' => -2,
                            'source_code' => 'circumstances',
                            'scope' => 'defense_against_attacker',
                            'consumes' => 'first_defense',
                            'expires' => 'attacker_turn',
                        ]],
                    ],
                ],
                'token_spend' => [
                    'resource_code' => 'concentration',
                    'check' => 'check-hit',
                    'bonus' => ['target' => 'accuracy', 'amount' => 1],
                ],
                'spell_source_power' => [
                    'scope' => ['kind' => 'any'],
                    'amount' => ['type' => 'ability_level', 'ability_code' => 'strike'],
                ],
                'reaction' => ['trigger' => 'strike', 'window' => 'before_defense', 'performer' => 'third_party'],
                'support' => ['sides' => ['attacker'], 'advantage' => 1],
                'zones' => [],
                'requirements' => [],
                'grants' => [],
                'parent_ability_code' => null,
            ]), null);
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::fail(json_encode($exception->getErrorDetails()));
        }
        self::assertTrue(true);
    }

    /**
     * Дополнительный бюджет и продление покупки проходят проверку спеки.
     *
     * @return void
     */
    public function testGrantedBudgetAndPurchaseExtensionAreAccepted(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, $this->abilityEntries([
                'type' => 'trait',
                'zones' => [],
                'granted_budget' => [
                    'zone_code' => 'spirit',
                    'total' => 2,
                    'access' => ['strike'],
                ],
                'requirements' => [],
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'purchase_extension',
                        'ability_code' => 'strike',
                        'parameter_code' => 'x',
                        'zone_code' => 'spirit',
                        'extra_levels' => 1,
                        'per_unit' => 2,
                        'permanent' => true,
                    ]],
                ]],
                'parent_ability_code' => null,
            ]), null);
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::fail(json_encode($exception->getErrorDetails()));
        }

        self::assertTrue(true);
    }

    /**
     * Тиковый флаг в новой публикации не проходит.
     *
     * @return void
     */
    public function testLegacyTickFlagRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('blood-loss', new RuleVersionBody('state', 'Blood', '', [
                    'value_type' => 'number',
                    'aggregation' => 'sum',
                    'blood_loss' => true,
                ], [], [], 'needs_work')),
            ], null);
            self::fail('legacy tick flag must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertContains(
                'state.blood_loss: тиковый флаг удалён, тик задаётся в ticks',
                $exception->getErrorDetails()['problems'][0]['messages'],
            );
        }
    }

    /**
     * damage_over_time в effects не публикуется.
     *
     * @return void
     */
    public function testDamageOverTimeInEffectsRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('burning', new RuleVersionBody('state', 'Burning', '', [
                    'value_type' => 'number',
                    'aggregation' => 'sum',
                    'effects' => [['type' => 'damage_over_time', 'damage' => ['kind' => 'fixed', 'amount' => 1]]],
                ], [], [], 'needs_work')),
            ], null);
            self::fail('damage_over_time in effects must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertContains(
                'state.effects: damage_over_time переносится в ticks',
                $exception->getErrorDetails()['problems'][0]['messages'],
            );
        }
    }

    /**
     * state_add в flag-цель не публикуется.
     *
     * @return void
     */
    public function testStateAddToFlagRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('weak', new RuleVersionBody('state', 'Weak', '', [
                    'value_type' => 'flag',
                    'aggregation' => 'max',
                ], [], [], 'needs_work')),
                RuleCommitEntry::put('wound', new RuleVersionBody('state', 'Wound', '', [
                    'value_type' => 'number',
                    'aggregation' => 'sum',
                    'ticks' => [[
                        'type' => 'state_add',
                        'target_state_code' => 'weak',
                        'amount' => 1,
                    ]],
                ], [], [], 'needs_work')),
            ], null);
            self::fail('state_add to flag must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertContains(
                'state.ticks.state_add: цель «weak» должна быть number/sum',
                $exception->getErrorDetails()['problems'][0]['messages'],
            );
        }
    }

    /**
     * Серверная проверка без своего пула не публикуется.
     *
     * @return void
     */
    public function testServerCheckWithoutPoolRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('unstable', new RuleVersionBody('state', 'Unstable', '', [
                    'value_type' => 'number',
                    'aggregation' => 'sum',
                    'increase_check_code' => 'check-unstable',
                ], [], [], 'needs_work')),
                RuleCommitEntry::put('check-unstable', new RuleVersionBody('check', 'Check', '', [
                    'difficulty_input' => ['kind' => 'from_state', 'state_code' => 'unstable'],
                ], [], [], 'needs_work')),
            ], null);
            self::fail('server check without pool must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            self::assertContains(
                'state.check_code: серверная проверка «check-unstable» должна задавать характеристику или roll_pool',
                $exception->getErrorDetails()['problems'][0]['messages'],
            );
        }
    }

    /**
     * Старый грант state_code/amount не публикуется.
     *
     * @return void
     */
    public function testLegacyStateGrantRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, $this->abilityEntries([
                'type' => 'trait',
                'grants' => [[
                    'type' => 'state_modify',
                    'state_code' => 'attractiveness',
                    'amount' => ['type' => 'fixed', 'value' => 1],
                    'source_code' => 'from-appearance',
                ]],
            ]), null);
            self::fail('legacy state grant must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            $found = false;
            foreach ($exception->getErrorDetails()['problems'] as $problem) {
                if (in_array('grant.state_modify: старая форма state_code/amount запрещена', $problem['messages'], true)) {
                    $found = true;
                }
            }

            self::assertTrue($found);
        }
    }

    /**
     * Цикл тиков не публикуется.
     *
     * @return void
     */
    public function testTickCycleRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('a', new RuleVersionBody('state', 'A', '', [
                    'value_type' => 'number',
                    'aggregation' => 'sum',
                    'ticks' => [['type' => 'state_add', 'target_state_code' => 'b', 'amount' => 1]],
                ], [], [], 'needs_work')),
                RuleCommitEntry::put('b', new RuleVersionBody('state', 'B', '', [
                    'value_type' => 'number',
                    'aggregation' => 'sum',
                    'ticks' => [['type' => 'state_add', 'target_state_code' => 'a', 'amount' => 1]],
                ], [], [], 'needs_work')),
            ], null);
            self::fail('tick cycle must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            $found = false;
            foreach ($exception->getErrorDetails()['problems'] as $problem) {
                foreach ($problem['messages'] as $message) {
                    if (str_contains($message, 'cycle')) {
                        $found = true;
                    }
                }
            }

            self::assertTrue($found);
        }
    }

    /**
     * Два set одной пары «цель + поле» не публикуются.
     *
     * @return void
     */
    public function testDuplicateSetRejects(): void
    {
        $guard = new RuleRevisionSpecGuard($this->createMock(IRules::class));
        try {
            $guard->assertEntries(1, [
                RuleCommitEntry::put('poisoning', new RuleVersionBody('state', 'Poison', '', [
                    'value_type' => 'number',
                    'aggregation' => 'sum',
                ], [], [], 'needs_work')),
                RuleCommitEntry::put('wooden-flesh', new RuleVersionBody('state', 'Wood', '', [
                    'value_type' => 'number',
                    'aggregation' => 'sum',
                    'effects' => [
                        ['type' => 'state_modify', 'target_state_code' => 'poisoning',
                            'target' => 'value', 'operation' => 'set', 'value' => 1],
                        ['type' => 'state_modify', 'target_state_code' => 'poisoning',
                            'target' => 'value', 'operation' => 'set', 'value' => 2],
                    ],
                ], [], [], 'needs_work')),
            ], null);
            self::fail('duplicate set must reject');
        } catch (RuleSpaceSpecRejectedException $exception) {
            $found = false;
            foreach ($exception->getErrorDetails()['problems'] as $problem) {
                foreach ($problem['messages'] as $message) {
                    if (str_contains($message, 'set для poisoning.value')) {
                        $found = true;
                    }
                }
            }

            self::assertTrue($found);
        }
    }

    /**
     * Состав с ходовым ресурсом и способностью.
     *
     * @param array<string, mixed> $spec Спека способности.
     *
     * @return array<int, RuleCommitEntry> Состав.
     */
    private function abilityEntries(array $spec): array
    {
        return [
            RuleCommitEntry::put('action-points', new RuleVersionBody(
                'resource',
                'Очки Действий',
                '',
                ['is_dimensional' => false, 'auto_add' => true, 'check_token' => false, 'turn_refill' => true],
                [],
                [],
                'ready',
            )),
            RuleCommitEntry::put('strike', new RuleVersionBody('ability', 'Удар', '', $spec, [], [], 'needs_work')),
        ];
    }
}
