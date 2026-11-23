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
