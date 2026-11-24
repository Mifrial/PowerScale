<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Tests;

use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\AddScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\StateFieldScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\StateTotalScalar;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\Scalar\TargetFieldScalar;
use Mifrial\Roleplay\Rule\Dto\StateRow;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Exception\RuleSpecShapeException;
use Mifrial\Roleplay\Rule\Service\FormulaEvaluations;
use Mifrial\Roleplay\Rule\Spec\Formulas;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use PHPUnit\Framework\TestCase;

/**
 * Формульный контекст состояний: state_field, target_field, state_total, if.
 */
final class StateFormulaTest extends TestCase
{
    private FormulaEvaluations $evaluations;

    /**
     * Обходчик.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->evaluations = new FormulaEvaluations();
    }

    /**
     * state_field по чужому коду читает строку проекции.
     *
     * @return void
     */
    public function testStateFieldByCode(): void
    {
        $node = Formulas::scalarNode([
            'type' => 'state_field',
            'state_code' => 'wound',
            'field' => 'value',
        ]);
        $context = (new FormulaContext())->withStateRows([
            'wound' => [new StateRow('wound', null, new DimensionalNumber(2, 1))],
        ], []);

        self::assertInstanceOf(StateFieldScalar::class, $node);
        self::assertSame(4, $this->evaluations->evaluateScalar($node, $context));
    }

    /**
     * state_field без кода читает текущую строку и её параметры.
     *
     * @return void
     */
    public function testStateFieldOfCurrentRow(): void
    {
        $value = Formulas::scalarNode(['type' => 'state_field', 'field' => 'value']);
        $parameter = Formulas::scalarNode([
            'type' => 'state_field',
            'field' => 'parameters.bandage',
        ]);
        $context = (new FormulaContext())->withStateRow(
            new StateRow('wound', 5, null, ['bandage' => 2]),
        );

        self::assertSame(5, $this->evaluations->evaluateScalar($value, $context));
        self::assertSame(2, $this->evaluations->evaluateScalar($parameter, $context));
    }

    /**
     * state_field без кода вне строки — ошибка.
     *
     * @return void
     */
    public function testStateFieldWithoutRowIsRejected(): void
    {
        $node = Formulas::scalarNode(['type' => 'state_field', 'field' => 'value']);

        $this->expectException(RuleInvalidException::class);

        $this->evaluations->evaluateScalar($node, new FormulaContext());
    }

    /**
     * Отсутствующий параметр — ошибка, а не ноль.
     *
     * @return void
     */
    public function testMissingParameterIsRejected(): void
    {
        $node = Formulas::scalarNode([
            'type' => 'state_field',
            'state_code' => 'wound',
            'field' => 'parameters.clotting',
        ]);
        $context = (new FormulaContext())->withStateRows(['wound' => [new StateRow('wound', 3)]], []);

        $this->expectException(RuleInvalidException::class);

        $this->evaluations->evaluateScalar($node, $context);
    }

    /**
     * independent-состояние не адресуется state_field.
     *
     * @return void
     */
    public function testMultipleRowsAreRejected(): void
    {
        $node = Formulas::scalarNode([
            'type' => 'state_field',
            'state_code' => 'wound',
            'field' => 'value',
        ]);
        $context = (new FormulaContext())->withStateRows([
            'wound' => [new StateRow('wound', 1), new StateRow('wound', 2)],
        ], []);

        $this->expectException(RuleInvalidException::class);

        $this->evaluations->evaluateScalar($node, $context);
    }

    /**
     * target_field читает цель модификатора.
     *
     * @return void
     */
    public function testTargetField(): void
    {
        $node = Formulas::scalarNode(['type' => 'target_field', 'field' => 'parameters.strength']);
        $context = (new FormulaContext())->withTargetState(
            new StateRow('poisoning', 3, null, ['strength' => new DimensionalNumber(2, 0)]),
        );

        self::assertInstanceOf(TargetFieldScalar::class, $node);
        self::assertSame(2, $this->evaluations->evaluateScalar($node, $context));
    }

    /**
     * target_field без цели — ошибка.
     *
     * @return void
     */
    public function testTargetFieldWithoutTargetIsRejected(): void
    {
        $node = Formulas::scalarNode(['type' => 'target_field', 'field' => 'value']);

        $this->expectException(RuleInvalidException::class);

        $this->evaluations->evaluateScalar($node, new FormulaContext());
    }

    /**
     * state_total: нет кода — 0, есть — итог.
     *
     * @return void
     */
    public function testStateTotal(): void
    {
        $node = Formulas::scalarNode(['type' => 'state_total', 'state_code' => 'blood-loss']);

        self::assertInstanceOf(StateTotalScalar::class, $node);
        self::assertSame(0, $this->evaluations->evaluateScalar($node, new FormulaContext()));
        self::assertSame(
            7,
            $this->evaluations->evaluateScalar($node, (new FormulaContext())->withStateRows([], ['blood-loss' => 7])),
        );
    }

    /**
     * Арифметика, минимум/максимум, clamp и floor_div.
     *
     * @return void
     */
    public function testArithmeticNodes(): void
    {
        $context = new FormulaContext();

        self::assertSame(7, $this->evaluations->evaluateScalar(
            Formulas::scalarNode([
                'type' => 'subtract',
                'items' => [['type' => 'fixed', 'value' => 10], ['type' => 'fixed', 'value' => 3]],
            ]),
            $context,
        ));
        self::assertSame(24, $this->evaluations->evaluateScalar(
            Formulas::scalarNode([
                'type' => 'multiply',
                'items' => [['type' => 'fixed', 'value' => 2], ['type' => 'fixed', 'value' => 3], ['type' => 'fixed', 'value' => 4]],
            ]),
            $context,
        ));
        self::assertSame(2, $this->evaluations->evaluateScalar(
            Formulas::scalarNode([
                'type' => 'min',
                'items' => [['type' => 'fixed', 'value' => 5], ['type' => 'fixed', 'value' => 2]],
            ]),
            $context,
        ));
        self::assertSame(5, $this->evaluations->evaluateScalar(
            Formulas::scalarNode([
                'type' => 'max',
                'items' => [['type' => 'fixed', 'value' => 5], ['type' => 'fixed', 'value' => 2]],
            ]),
            $context,
        ));
        self::assertSame(4, $this->evaluations->evaluateScalar(
            Formulas::scalarNode([
                'type' => 'clamp',
                'value' => ['type' => 'fixed', 'value' => 9],
                'min' => ['type' => 'fixed', 'value' => 1],
                'max' => ['type' => 'fixed', 'value' => 4],
            ]),
            $context,
        ));
        self::assertSame(3, $this->evaluations->evaluateScalar(
            Formulas::scalarNode([
                'type' => 'floor_div',
                'dividend' => ['type' => 'fixed', 'value' => 10],
                'divisor' => ['type' => 'fixed', 'value' => 3],
            ]),
            $context,
        ));
    }

    /**
     * Деление на ноль в рантайме — ошибка.
     *
     * @return void
     */
    public function testZeroDivisorIsRejected(): void
    {
        $node = Formulas::scalarNode([
            'type' => 'floor_div',
            'dividend' => ['type' => 'fixed', 'value' => 10],
            'divisor' => ['type' => 'fixed', 'value' => 0],
        ]);

        $this->expectException(RuleInvalidException::class);

        $this->evaluations->evaluateScalar($node, new FormulaContext());
    }

    /**
     * if с is_set, is_true, gte и state_present.
     *
     * @return void
     */
    public function testConditions(): void
    {
        $isSet = Formulas::scalarNode([
            'type' => 'if',
            'condition' => ['type' => 'is_set', 'field' => 'parameters.heldBy'],
            'then' => ['type' => 'fixed', 'value' => 1],
            'else' => ['type' => 'fixed', 'value' => 0],
        ]);
        $isTrue = Formulas::scalarNode([
            'type' => 'if',
            'condition' => ['type' => 'is_true', 'field' => 'parameters.aided'],
            'then' => ['type' => 'fixed', 'value' => 2],
            'else' => ['type' => 'fixed', 'value' => 0],
        ]);
        $gte = Formulas::scalarNode([
            'type' => 'if',
            'condition' => [
                'type' => 'gte',
                'left' => ['type' => 'fixed', 'value' => 5],
                'right' => ['type' => 'fixed', 'value' => 3],
            ],
            'then' => ['type' => 'fixed', 'value' => 4],
            'else' => ['type' => 'fixed', 'value' => 0],
        ]);
        $present = Formulas::scalarNode([
            'type' => 'if',
            'condition' => ['type' => 'state_present', 'state_code' => 'poisoning'],
            'then' => ['type' => 'fixed', 'value' => 3],
            'else' => ['type' => 'fixed', 'value' => 0],
        ]);

        self::assertSame(
            0,
            $this->evaluations->evaluateScalar($isSet, (new FormulaContext())->withStateRow(
                new StateRow('wound', 3, null, ['heldBy' => null]),
            )),
        );
        self::assertSame(
            1,
            $this->evaluations->evaluateScalar($isSet, (new FormulaContext())->withStateRow(
                new StateRow('wound', 3, null, ['heldBy' => ['kind' => 'npc', 'id' => 4]]),
            )),
        );
        self::assertSame(
            2,
            $this->evaluations->evaluateScalar($isTrue, (new FormulaContext())->withStateRow(
                new StateRow('wound', 3, null, ['aided' => true]),
            )),
        );
        self::assertSame(4, $this->evaluations->evaluateScalar($gte, new FormulaContext()));
        self::assertSame(
            0,
            $this->evaluations->evaluateScalar($present, (new FormulaContext())->withStateRows([
                'poisoning' => [new StateRow('poisoning', 1, null, [], true)],
            ], [])),
        );
        self::assertSame(
            3,
            $this->evaluations->evaluateScalar($present, (new FormulaContext())->withStateRows([
                'poisoning' => [new StateRow('poisoning', 1)],
            ], [])),
        );
    }

    /**
     * Все копии контекста сохраняют строки, итоги, строку и цель.
     *
     * @return void
     */
    public function testContextCopiesKeepStateFields(): void
    {
        $context = (new FormulaContext())
            ->withStateRows(['wound' => [new StateRow('wound', 4)], 'blood-loss' => [new StateRow('blood-loss', 2)]], ['blood-loss' => 2])
            ->withStateRow(new StateRow('wound', 4, null, ['bandage' => 1]))
            ->withTargetState(new StateRow('poisoning', 3));

        $copies = [
            $context->mergeCharacteristics([]),
            $context->withCharacteristic('strength', new DimensionalNumber(3, 0)),
            $context->withActionCharacteristic('strike', 'strength', new DimensionalNumber(3, 0)),
            $context->withActionCharacteristics([]),
            $context->withActionCharacteristicModifier(1),
        ];

        foreach ($copies as $copy) {
            self::assertNotNull($copy->getStateRow());
            self::assertNotNull($copy->getTargetState());
            self::assertSame(4, $copy->findStateValue('wound'));
            self::assertSame(2, $copy->findStateTotal('blood-loss'));
        }
    }

    /**
     * state_present не число: парсер отклоняет узел в скалярном поле.
     *
     * @return void
     */
    public function testStatePresentIsNotScalar(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        Formulas::scalarNode(['type' => 'state_present', 'state_code' => 'poisoning']);
    }

    /**
     * Чужое поле state_field — отказ формы.
     *
     * @return void
     */
    public function testUnknownFieldIsRejected(): void
    {
        $this->expectException(RuleSpecShapeException::class);

        Formulas::scalarNode(['type' => 'state_field', 'field' => 'duration']);
    }

    /**
     * add возвращает узлы в исходном порядке.
     *
     * @return void
     */
    public function testAddNodeKeepsItems(): void
    {
        $node = Formulas::scalarNode([
            'type' => 'add',
            'items' => [['type' => 'fixed', 'value' => 1], ['type' => 'fixed', 'value' => 2]],
        ]);

        self::assertInstanceOf(AddScalar::class, $node);
        self::assertCount(2, $node->getItems());
    }
}
