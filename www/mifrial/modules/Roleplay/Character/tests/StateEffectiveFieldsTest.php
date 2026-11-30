<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\StateModifierSource;
use Mifrial\Roleplay\Character\Service\Sheet\StateEffectiveFields;
use Mifrial\Roleplay\Character\Service\Sheet\StateFieldModifiers;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateModify;
use Mifrial\Roleplay\Rule\Service\FormulaEvaluations;
use Mifrial\Roleplay\Rule\Spec\Formulas;
use PHPUnit\Framework\TestCase;

/**
 * Эффективная проекция stateFields: слияние, clamp, производные и state_modify.
 */
final class StateEffectiveFieldsTest extends TestCase
{
    /**
     * Сборка с обычным контекстом.
     *
     * @param array<int, CharacterResolvedRule> $rules Правила.
     * @param array<string, mixed> $sheet Лист.
     * @param array<int, StateModifierSource> $grants Гранты.
     *
     * @return array<string, mixed> stateFields.
     */
    private function fields(array $rules, array $sheet, array $grants = []): array
    {
        return (new StateEffectiveFields(new FormulaEvaluations(), new StateFieldModifiers()))->build(
            new CharacterRuleSlice(1, 1, 'world', $rules, []),
            $sheet,
            new FormulaContext(),
            $grants,
        );
    }

    /**
     * sum и max сливают строки и параметры.
     *
     * @return void
     */
    public function testMergeRowsAndParameters(): void
    {
        $fields = $this->fields(
            [$this->state('blood-loss', ['aggregation' => 'sum'])],
            ['states' => [
                ['stateRuleCode' => 'blood-loss', 'value' => 2, 'id' => 1, 'parameters' => ['a' => 1]],
                ['stateRuleCode' => 'blood-loss', 'value' => 3, 'id' => 2, 'parameters' => ['b' => 2]],
            ]],
        );

        self::assertSame(5, $fields['blood-loss']['total']);
        self::assertCount(1, $fields['blood-loss']['rows']);
        self::assertSame(5, $fields['blood-loss']['rows'][0]['value']);
        self::assertSame(['a' => 1, 'b' => 2], $fields['blood-loss']['rows'][0]['parameters']);
    }

    /**
     * set берёт последнюю строку, а не сумму.
     *
     * @return void
     */
    public function testSetTakesLastRow(): void
    {
        $fields = $this->fields(
            [$this->state('trance', ['aggregation' => 'set', 'value_min' => 0, 'value_max' => 3])],
            ['states' => [
                ['stateRuleCode' => 'trance', 'value' => 1, 'id' => 1],
                ['stateRuleCode' => 'trance', 'value' => 3, 'id' => 2],
            ]],
        );

        self::assertSame(3, $fields['trance']['total']);
        self::assertCount(1, $fields['trance']['rows']);
        self::assertSame(3, $fields['trance']['rows'][0]['value']);
    }

    /**
     * per_unit от нулевого источника не трогает цель.
     *
     * @return void
     */
    public function testPerUnitZeroSourceIsNoOp(): void
    {
        $fields = $this->fields(
            [
                $this->state('target', ['aggregation' => 'sum']),
                $this->state('source', ['aggregation' => 'set'], [
                    ['type' => 'state_modify', 'target_state_code' => 'target', 'target' => 'value',
                        'operation' => 'multiply', 'value' => ['type' => 'fixed', 'value' => 3], 'per_unit' => true],
                ]),
            ],
            ['states' => [
                ['stateRuleCode' => 'target', 'value' => 2, 'id' => 1],
                ['stateRuleCode' => 'source', 'value' => 0, 'id' => 2],
            ]],
        );

        self::assertSame(2, $fields['target']['total']);
    }

    /**
     * Границы клампят и строку, и агрегат.
     *
     * @return void
     */
    public function testValueBounds(): void
    {
        $fields = $this->fields(
            [$this->state('wound', ['aggregation' => 'sum', 'value_min' => 1, 'value_max' => 4])],
            ['states' => [['stateRuleCode' => 'wound', 'value' => 10, 'id' => 1]]],
        );

        self::assertSame(4, $fields['wound']['total']);
        self::assertSame(4, $fields['wound']['rows'][0]['value']);
    }

    /**
     * Грант создаёт производную строку без реальной строки.
     *
     * @return void
     */
    public function testDerivedValueFromGrant(): void
    {
        $grant = new StateModifierSource(
            new StateModify('attractiveness', 'value', 'add', Formulas::scalar(['value' => ['type' => 'fixed', 'value' => 2]], 'value'), false, null, null),
            'grace',
            1,
        );
        $fields = $this->fields(
            [$this->state('attractiveness', ['aggregation' => 'sum'])],
            ['states' => []],
            [$grant],
        );

        self::assertSame(2, $fields['attractiveness']['total']);
        self::assertTrue($fields['attractiveness']['rows'][0]['derived'] ?? false);
        self::assertSame(2, $fields['attractiveness']['rows'][0]['value']);
    }

    /**
     * Композиция: умножение/сложение, затем set.
     *
     * @return void
     */
    public function testCompositionAndSet(): void
    {
        $fields = $this->fields(
            [
                $this->state('target', ['aggregation' => 'sum']),
                $this->state('source', ['value_type' => 'flag'], [
                    ['type' => 'state_modify', 'target_state_code' => 'target', 'target' => 'value',
                        'operation' => 'multiply', 'value' => ['type' => 'fixed', 'value' => 3]],
                    ['type' => 'state_modify', 'target_state_code' => 'target', 'target' => 'value',
                        'operation' => 'add', 'value' => ['type' => 'fixed', 'value' => 1]],
                    ['type' => 'state_modify', 'target_state_code' => 'target', 'target' => 'value',
                        'operation' => 'set', 'value' => ['type' => 'fixed', 'value' => 7]],
                ]),
            ],
            ['states' => [
                ['stateRuleCode' => 'target', 'value' => 1, 'id' => 1],
                ['stateRuleCode' => 'source', 'id' => 2],
            ]],
        );

        self::assertSame(7, $fields['target']['rows'][0]['value']);
        self::assertSame(7, $fields['target']['total']);
    }

    /**
     * per_unit умножает на сырое значение источника.
     *
     * @return void
     */
    public function testPerUnitUsesRawSource(): void
    {
        $fields = $this->fields(
            [
                $this->state('target', ['aggregation' => 'sum']),
                $this->state('source', ['aggregation' => 'sum'], [
                    ['type' => 'state_modify', 'target_state_code' => 'target', 'target' => 'value',
                        'operation' => 'add', 'value' => ['type' => 'fixed', 'value' => 3], 'per_unit' => true],
                ]),
            ],
            ['states' => [['stateRuleCode' => 'source', 'value' => 2, 'id' => 1]]],
        );

        self::assertSame(6, $fields['target']['rows'][0]['value']);
    }

    /**
     * Подавленное состояние не даёт тотала и помечено.
     *
     * @return void
     */
    public function testSuppressionIsProjection(): void
    {
        $fields = $this->fields(
            [
                $this->state('dominant', ['value_type' => 'flag', 'suppressed_state_codes' => ['weak']]),
                $this->state('weak', ['aggregation' => 'sum']),
            ],
            ['states' => [
                ['stateRuleCode' => 'dominant', 'id' => 1],
                ['stateRuleCode' => 'weak', 'value' => 4, 'id' => 2],
            ]],
        );

        self::assertTrue($fields['weak']['rows'][0]['suppressed'] ?? false);
        self::assertSame(0, $fields['weak']['total']);
    }

    /**
     * DOT: период, урон по параметру и затухание.
     *
     * @return void
     */
    public function testDamageOverTimeFields(): void
    {
        $fields = $this->fields(
            [$this->state('poisoning', ['value_type' => 'flag', 'aggregation' => 'independent'], [], [
                ['type' => 'damage_over_time', 'damage' => ['kind' => 'parameter', 'parameter' => 'strength'],
                    'periodicity' => ['kind' => 'literal', 'value' => 2, 'step' => 'turn'],
                    'decay' => ['kind' => 'fixed', 'value' => 1]],
            ])],
            ['states' => [[
                'stateRuleCode' => 'poisoning',
                'id' => 1,
                'parameters' => ['strength' => 3, 'period_left' => 2],
            ]]],
        );

        $row = $fields['poisoning']['rows'][0];
        self::assertSame(2, $row['period']);
        self::assertSame(3, $row['damage']);
        self::assertSame(['kind' => 'fixed', 'value' => 1], $row['decay']);
        self::assertSame(2, $row['parameters']['period_left']);
    }

    /**
     * Размерное выведение из параметров строки сводится к внутреннему узлу.
     *
     * @return void
     */
    public function testDimensionalDecayParameter(): void
    {
        $fields = $this->fields(
            [$this->state('poisoning', ['value_type' => 'flag', 'aggregation' => 'independent'], [], [
                ['type' => 'damage_over_time', 'damage' => ['kind' => 'parameter', 'parameter' => 'strength']],
            ])],
            ['states' => [[
                'stateRuleCode' => 'poisoning',
                'id' => 1,
                'parameters' => [
                    'strength' => ['base' => 4, 'size' => 1],
                    'decay' => ['kind' => 'dimensional', 'base' => 1, 'size' => 0],
                ],
            ]]],
        );

        self::assertSame(
            ['kind' => 'dimensional', 'value' => ['base' => 1, 'size' => 0]],
            $fields['poisoning']['rows'][0]['decay'],
        );
    }

    /**
     * `state_modify decay` с `set` заменяет узел затухания целиком.
     *
     * @return void
     */
    public function testDecaySetReplacesNode(): void
    {
        $fields = $this->fields(
            [
                $this->state('poisoning', ['value_type' => 'flag', 'aggregation' => 'independent'], [], [
                    ['type' => 'damage_over_time', 'damage' => ['kind' => 'parameter', 'parameter' => 'strength'],
                        'decay' => ['kind' => 'fixed', 'value' => 1]],
                ]),
                $this->state('antidote', ['value_type' => 'flag'], [
                    ['type' => 'state_modify', 'target_state_code' => 'poisoning', 'target' => 'decay',
                        'operation' => 'set', 'decay' => ['kind' => 'dimensional', 'base' => 2, 'size' => 1]],
                ]),
            ],
            ['states' => [
                ['stateRuleCode' => 'poisoning', 'id' => 1, 'parameters' => ['strength' => 3]],
                ['stateRuleCode' => 'antidote', 'id' => 2],
            ]],
        );

        self::assertSame(
            ['kind' => 'dimensional', 'value' => ['base' => 2, 'size' => 1]],
            $fields['poisoning']['rows'][0]['decay'],
        );
    }

    /**
     * damage-цепочка state_add сохраняется в damageModifiers.
     *
     * @return void
     */
    public function testDamageChainFromStateAdd(): void
    {
        $fields = $this->fields(
            [
                $this->state('blood-loss', ['aggregation' => 'sum'], [
                    ['type' => 'state_modify', 'target_state_code' => 'blood-loss', 'target' => 'damage',
                        'operation' => 'add', 'value' => ['type' => 'fixed', 'value' => 2]],
                ]),
                $this->state('wound', ['value_type' => 'dimensional', 'aggregation' => 'independent'], [], [
                    ['type' => 'state_add', 'target_state_code' => 'blood-loss', 'amount' => ['type' => 'fixed', 'value' => 1]],
                ]),
            ],
            ['states' => [
                ['stateRuleCode' => 'blood-loss', 'value' => 1, 'id' => 1],
                ['stateRuleCode' => 'wound', 'value' => ['base' => 1, 'size' => 0], 'id' => 2],
            ]],
        );

        self::assertSame(
            [['operation' => 'add', 'value' => 2]],
            $fields['blood-loss']['rows'][0]['damageModifiers'],
        );
    }

    /**
     * Незаданный target_field вне state_modify — ошибка формы, а не тихий ноль.
     *
     * @return void
     */
    public function testUnknownModifyShapeIsRejected(): void
    {
        $rule = $this->state('broken', [], [
            ['type' => 'state_modify', 'target_state_code' => 'broken', 'target' => 'duration',
                'operation' => 'add', 'value' => ['type' => 'fixed', 'value' => 1]],
        ]);

        self::assertTrue($rule->isSpecBroken());
        self::assertNull($rule->getSpec());
    }

    /**
     * Состояние.
     *
     * @param string $code Код.
     * @param array<string, mixed> $spec Дополнительные поля.
     * @param array<int, array<string, mixed>> $effects Эффекты.
     * @param array<int, array<string, mixed>> $ticks Тики.
     *
     * @return CharacterResolvedRule Правило.
     */
    private function state(string $code, array $spec = [], array $effects = [], array $ticks = []): CharacterResolvedRule
    {
        $document = ['value_type' => 'number', 'aggregation' => 'sum', ...$spec];
        if ($effects !== []) {
            $document['effects'] = $effects;
        }

        if ($ticks !== []) {
            $document['ticks'] = $ticks;
        }

        return new CharacterResolvedRule(
            new RuleVersionRecord(1, 1, $code, true, 'state', 'Name', '', $document, [], [], 'needs_work', '', DateTime::now()),
            [],
        );
    }
}
