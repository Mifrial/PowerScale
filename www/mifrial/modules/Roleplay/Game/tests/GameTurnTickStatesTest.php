<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\CharacterSheetFormulaContext;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDonorGrants;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterGrantParameters;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterRaceAbilityCodes;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterStateModifierGrants;
use Mifrial\Roleplay\Character\Service\Sheet\StateEffectiveFields;
use Mifrial\Roleplay\Character\Service\Sheet\StateFieldModifiers;
use Mifrial\Roleplay\Game\Service\GameTurnTickStates;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Service\FormulaEvaluations;
use Mifrial\Roleplay\Rule\Service\StateTickGraph;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Тиковые state-эффекты без бросков: add, raise и шаг значения.
 */
final class GameTurnTickStatesTest extends TestCase
{
    /**
     * state_add с per_unit прибавляет effective-значение источника.
     *
     * @return void
     */
    public function testStateAddUsesEffectiveSource(): void
    {
        $slice = $this->slice([
            $this->state('blood', ['value_type' => 'number', 'aggregation' => 'sum']),
            $this->state('gash', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'ticks' => [[
                    'type' => 'state_add',
                    'target_state_code' => 'blood',
                    'amount' => ['type' => 'fixed', 'value' => 1],
                    'per_unit' => true,
                ]],
            ]),
        ]);
        $built = $this->engine()->buildState($slice, $this->sheet([
            'states' => [
                ['stateRuleCode' => 'blood', 'value' => 1, 'id' => 1],
                ['stateRuleCode' => 'gash', 'value' => 2, 'id' => 2],
            ],
        ]), []);

        self::assertSame(3, $built['working']->fields()['blood']['total']);
        self::assertSame(1, $built['increase']['blood']['before']);
        self::assertSame(3, $built['increase']['blood']['after']);
    }

    /**
     * Первый state_add в отсутствующую цель берёт damage-цепочку из плана.
     *
     * @return void
     */
    public function testStateAddIntoMissingTargetUsesPlanDamageChain(): void
    {
        $slice = $this->slice([
            $this->state('blood-loss', ['value_type' => 'number', 'aggregation' => 'sum']),
            $this->state('wound', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'effects' => [[
                    'type' => 'state_modify',
                    'target_state_code' => 'blood-loss',
                    'target' => 'damage',
                    'operation' => 'divide',
                    'value' => ['type' => 'fixed', 'value' => 2],
                ]],
                'ticks' => [[
                    'type' => 'state_add',
                    'target_state_code' => 'blood-loss',
                    'amount' => ['type' => 'fixed', 'value' => 9],
                ]],
            ]),
        ]);
        $built = $this->engine()->buildState($slice, $this->sheet([
            'states' => [['stateRuleCode' => 'wound', 'value' => 1, 'id' => 1]],
        ]), []);

        self::assertSame(4, $built['working']->fields()['blood-loss']['total']);
    }

    /**
     * Цепочка damage цели применяется и к существующей строке.
     *
     * @return void
     */
    public function testStateAddIntoExistingTargetUsesDamageChain(): void
    {
        $slice = $this->slice([
            $this->state('blood-loss', ['value_type' => 'number', 'aggregation' => 'sum']),
            $this->state('wound', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'effects' => [[
                    'type' => 'state_modify',
                    'target_state_code' => 'blood-loss',
                    'target' => 'damage',
                    'operation' => 'divide',
                    'value' => ['type' => 'fixed', 'value' => 2],
                ]],
                'ticks' => [[
                    'type' => 'state_add',
                    'target_state_code' => 'blood-loss',
                    'amount' => ['type' => 'fixed', 'value' => 9],
                ]],
            ]),
        ]);
        $built = $this->engine()->buildState($slice, $this->sheet([
            'states' => [
                ['stateRuleCode' => 'blood-loss', 'value' => 1, 'id' => 1],
                ['stateRuleCode' => 'wound', 'value' => 1, 'id' => 2],
            ],
        ]), []);

        self::assertSame(5, $built['working']->fields()['blood-loss']['total']);
    }

    /**
     * Пассивный грант state_modify делит state_add так же, как эффект состояния.
     *
     * @return void
     */
    public function testGrantStateModifyDividesStateAdd(): void
    {
        $slice = $this->slice([
            $this->state('blood-loss', ['value_type' => 'number', 'aggregation' => 'sum']),
            $this->state('wound', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'ticks' => [[
                    'type' => 'state_add',
                    'target_state_code' => 'blood-loss',
                    'amount' => ['type' => 'fixed', 'value' => 9],
                ]],
            ]),
            $this->ability('woody-flesh', [
                'type' => 'trait',
                'zones' => [],
                'requirements' => [],
                'parent_ability_code' => null,
                'grants' => [[
                    'level' => 1,
                    'grants' => [[
                        'type' => 'state_modify',
                        'target_state_code' => 'blood-loss',
                        'target' => 'damage',
                        'operation' => 'divide',
                        'value' => ['type' => 'fixed', 'value' => 2],
                        'permanent' => true,
                    ]],
                ]],
            ]),
        ]);
        $built = $this->engine()->buildState($slice, $this->sheet([
            'abilityLevels' => ['woody-flesh' => 1],
            'states' => [['stateRuleCode' => 'wound', 'value' => 1, 'id' => 1]],
        ]), []);

        self::assertSame(4, $built['working']->fields()['blood-loss']['total']);
    }

    /**
     * state_raise даёт производный вклад floor(источник / every) в цель.
     *
     * @return void
     */
    public function testStateRaise(): void
    {
        $slice = $this->slice([
            $this->state('blood', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'ticks' => [['type' => 'state_raise', 'target_state_code' => 'exhaustion', 'every' => 10, 'offset' => 0]],
            ]),
            $this->state('exhaustion', ['value_type' => 'number', 'aggregation' => 'sum']),
        ]);
        $built = $this->engine()->buildState($slice, $this->sheet([
            'states' => [
                ['stateRuleCode' => 'blood', 'value' => 25, 'id' => 1],
                ['stateRuleCode' => 'exhaustion', 'value' => 1, 'id' => 2],
            ],
        ]), []);

        // 1 собственная запись + производные 2 от крови.
        self::assertSame(3, $built['working']->fields()['exhaustion']['total']);
        self::assertSame(2, $built['working']->fields()['exhaustion']['rows'][1]['value']);
        self::assertSame('blood', $built['working']->fields()['exhaustion']['rows'][1]['sourceRuleCode']);
    }

    /**
     * state_raise добавляет вклад источника поверх истощения другого происхождения.
     *
     * @return void
     */
    public function testStateRaiseAddsSourceContributionOverOtherRows(): void
    {
        $slice = $this->slice([
            $this->state('wound', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'ticks' => [[
                    'type' => 'state_add',
                    'target_state_code' => 'blood',
                    'amount' => ['type' => 'fixed', 'value' => 8],
                ]],
            ]),
            $this->state('blood', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'ticks' => [['type' => 'state_raise', 'target_state_code' => 'exhaustion', 'every' => 10, 'offset' => 0]],
            ]),
            $this->state('exhaustion', ['value_type' => 'number', 'aggregation' => 'sum']),
        ]);
        $built = $this->engine()->buildState($slice, $this->sheet([
            'states' => [
                ['stateRuleCode' => 'wound', 'value' => 1, 'id' => 1],
                ['stateRuleCode' => 'blood', 'value' => 4, 'id' => 2],
                ['stateRuleCode' => 'exhaustion', 'value' => 2, 'id' => 3],
            ],
        ]), []);

        self::assertSame(12, $built['working']->fields()['blood']['total']);
        self::assertSame(3, $built['working']->fields()['exhaustion']['total']);
        self::assertSame(2, $built['increase']['exhaustion']['before']);
        self::assertSame(3, $built['increase']['exhaustion']['after']);
    }

    /**
     * Шаг значения с remove_at_zero снимает строку.
     *
     * @return void
     */
    public function testValueStepRemovesSpentRow(): void
    {
        $slice = $this->slice([
            $this->state('burning', [
                'value_type' => 'number',
                'aggregation' => 'sum',
                'ticks' => [[
                    'type' => 'state_value_step',
                    'field' => 'value',
                    'amount' => ['type' => 'fixed', 'value' => -1],
                    'remove_at_zero' => true,
                ]],
            ]),
        ]);
        $built = $this->engine()->buildState($slice, $this->sheet([
            'states' => [['stateRuleCode' => 'burning', 'value' => 1, 'id' => 1]],
        ]), []);

        self::assertSame([['kind' => 'removeState', 'id' => 1]], $built['operations']);
        self::assertSame([], $built['working']->fields()['burning']['rows'] ?? []);
    }

    /**
     * Тик по выбранному коду снимает истощение и попадает в отчёт decrease.
     *
     * @return void
     */
    public function testTicksByCodeRemoveExhaustion(): void
    {
        $slice = $this->slice([
            $this->state('exhaustion', ['value_type' => 'number', 'aggregation' => 'sum']),
            $this->state('lineage', [
                'value_type' => 'flag',
                'aggregation' => 'max',
                'parameters' => [[
                    'code' => 'codes',
                    'type' => 'code',
                    'max_choices' => 3,
                    'default' => [],
                ]],
                'effects_by_code' => ['lineage-magic' => [[
                    'type' => 'characteristic_modify',
                    'characteristic_code' => 'magic-power',
                    'amount' => 3,
                ]]],
                'ticks_by_code' => ['lineage-energy' => [[
                    'type' => 'state_remove',
                    'target_state_code' => 'exhaustion',
                    'amount' => ['type' => 'fixed', 'value' => 1],
                    'per_unit' => false,
                ]]],
            ]),
        ]);
        $built = $this->engine()->buildState($slice, $this->sheet([
            'states' => [
                ['stateRuleCode' => 'exhaustion', 'value' => 2, 'id' => 1],
                ['stateRuleCode' => 'lineage', 'id' => 2, 'parameters' => ['codes' => ['lineage-energy']]],
            ],
        ]), []);

        self::assertSame(1, $built['working']->fields()['exhaustion']['total']);
        self::assertSame(2, $built['decrease']['exhaustion']['before']);
        self::assertSame(1, $built['decrease']['exhaustion']['after']);
        self::assertContains(
            ['kind' => 'putState', 'stateRuleCode' => 'exhaustion', 'value' => -1],
            $built['operations'],
        );
    }

    /**
     * Без выбранного кода тик не срабатывает; на нуле цель не уходит в минус.
     *
     * @return void
     */
    public function testTicksByCodeRequireSelectedCodeAndDoNotGoBelowZero(): void
    {
        $slice = $this->slice([
            $this->state('exhaustion', ['value_type' => 'number', 'aggregation' => 'sum']),
            $this->state('lineage', [
                'value_type' => 'flag',
                'aggregation' => 'max',
                'parameters' => [[
                    'code' => 'codes',
                    'type' => 'code',
                    'max_choices' => 3,
                    'default' => [],
                ]],
                'ticks_by_code' => ['lineage-energy' => [[
                    'type' => 'state_remove',
                    'target_state_code' => 'exhaustion',
                    'amount' => ['type' => 'fixed', 'value' => 1],
                ]]],
            ]),
        ]);
        $built = $this->engine()->buildState($slice, $this->sheet([
            'states' => [
                ['stateRuleCode' => 'exhaustion', 'value' => 0, 'id' => 1],
                ['stateRuleCode' => 'lineage', 'id' => 2, 'parameters' => ['codes' => ['lineage-energy']]],
            ],
        ]), []);
        self::assertSame([], $built['operations']);
        self::assertSame([], $built['decrease']);

        $built = $this->engine()->buildState($slice, $this->sheet([
            'states' => [
                ['stateRuleCode' => 'exhaustion', 'value' => 2, 'id' => 1],
                ['stateRuleCode' => 'lineage', 'id' => 2, 'parameters' => ['codes' => []]],
            ],
        ]), []);
        self::assertSame([], $built['operations']);
    }

    /**
     * Шаг duration уменьшает срок и снимает строку на нуле.
     *
     * @return void
     */
    public function testDurationStepCountsDownAndRemovesExpiredRow(): void
    {
        $slice = $this->slice([
            $this->state('lineage', [
                'value_type' => 'flag',
                'aggregation' => 'max',
                'parameters' => [['code' => 'duration', 'type' => 'duration', 'default' => 2]],
                'ticks' => [[
                    'type' => 'state_value_step',
                    'field' => 'duration',
                    'amount' => ['type' => 'fixed', 'value' => -1],
                    'remove_at_zero' => false,
                ]],
            ]),
        ]);
        $built = $this->engine()->buildState($slice, $this->sheet([
            'states' => [['stateRuleCode' => 'lineage', 'id' => 1, 'parameters' => ['duration' => 2]]],
        ]), []);
        self::assertContains(
            ['kind' => 'patchState', 'id' => 1, 'parameters' => ['duration' => 1]],
            $built['operations'],
        );

        $expired = $this->engine()->buildState($slice, $this->sheet([
            'states' => [['stateRuleCode' => 'lineage', 'id' => 2, 'parameters' => ['duration' => 1]]],
        ]), []);
        self::assertContains(['kind' => 'removeState', 'id' => 2], $expired['operations']);
    }

    /**
     * Движок без проверок и DOT: конструктор не нужен.
     *
     * @return GameTurnTickStates Движок.
     */
    private function engine(): GameTurnTickStates
    {
        $class = new ReflectionClass(GameTurnTickStates::class);
        $engine = $class->newInstanceWithoutConstructor();
        $evaluations = new FormulaEvaluations();
        $modifiers = new StateFieldModifiers();
        $effective = new StateEffectiveFields($evaluations, $modifiers);
        $raceCodes = new CharacterRaceAbilityCodes();
        $values = [
            'graph' => new StateTickGraph(),
            'effective' => $effective,
            'modifiers' => $modifiers,
            'grants' => new CharacterStateModifierGrants(
                new CharacterDonorGrants(),
                $raceCodes,
                new CharacterGrantParameters($raceCodes),
            ),
            'contexts' => new CharacterSheetFormulaContext(),
            'evaluations' => $evaluations,
        ];
        foreach ($values as $name => $value) {
            $property = $class->getProperty($name);
            $property->setAccessible(true);
            $property->setValue($engine, $value);
        }

        return $engine;
    }

    /**
     * Лист с минимумом полей для контекста.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<string, mixed> Лист.
     */
    private function sheet(array $sheet): array
    {
        return $sheet + ['abilityLevels' => [], 'characteristicPurchases' => []];
    }

    /**
     * Срез.
     *
     * @param array<int, CharacterResolvedRule> $rules Правила.
     *
     * @return CharacterRuleSlice Срез.
     */
    private function slice(array $rules): CharacterRuleSlice
    {
        return new CharacterRuleSlice(1, 1, 'world', $rules, []);
    }

    /**
     * Состояние.
     *
     * @param string $code Код.
     * @param array<string, mixed> $spec Поля spec.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function state(string $code, array $spec): CharacterResolvedRule
    {
        return $this->rule($code, 'state', $spec);
    }

    /**
     * Способность.
     *
     * @param string $code Код.
     * @param array<string, mixed> $spec Поля spec.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function ability(string $code, array $spec): CharacterResolvedRule
    {
        return $this->rule($code, 'ability', $spec);
    }

    /**
     * Правило без зависимостей.
     *
     * @param string $code Код.
     * @param string $type Тип.
     * @param array<string, mixed> $spec Поля spec.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function rule(string $code, string $type, array $spec): CharacterResolvedRule
    {
        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, $type, $code, '', $spec, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
