<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameMovementBounds;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\MovementAxisDistance;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation\MovementOperation;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\CurrentMovementStepNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\DimensionalNode;
use Mifrial\Roleplay\Rule\Dto\Spec\Formula\SizeGapTimesStepNode;
use Mifrial\Roleplay\Rule\Service\FormulaEvaluations;
use Mifrial\Roleplay\Rule\Spec\Formulas;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use Mifrial\Roleplay\Scene\Service\SceneUnits;
use PHPUnit\Framework\TestCase;

/**
 * Вилки движения `1`, `2+Δ`, `4+2Δ` через формулы.
 */
final class GameMovementBoundsTest extends TestCase
{
    private GameMovementBounds $bounds;

    private DimensionalNumber $step;

    /**
     * Оценка и шаг при разрешении 32.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->bounds = new GameMovementBounds(new FormulaEvaluations());
        $this->step = (new SceneUnits())->toIpari(1, 32);
    }

    /**
     * Бег: минимум один шаг, максимум `2+Δ`.
     *
     * @return void
     */
    public function testRunRange(): void
    {
        $axis = $this->runAxis();

        $range = $this->bounds->range($axis, $this->context());
        self::assertSame([1, -5], [$range['min']->getBase(), $range['min']->getSize()]);
        self::assertSame([2, -5], [$range['max']->getBase(), $range['max']->getSize()]);

        $delta = $this->bounds->range($axis, $this->context(1));
        self::assertSame([3, -5], [$delta['max']->getBase(), $delta['max']->getSize()]);
    }

    /**
     * Спринт: минимум два шага, максимум `4+2Δ`.
     *
     * @return void
     */
    public function testSprintRange(): void
    {
        $axis = $this->sprintAxis();

        $range = $this->bounds->range($axis, $this->context());
        self::assertSame([2, -5], [$range['min']->getBase(), $range['min']->getSize()]);
        self::assertSame([4, -5], [$range['max']->getBase(), $range['max']->getSize()]);

        $delta = $this->bounds->range($axis, $this->context(1));
        self::assertSame([2, -5], [$delta['min']->getBase(), $delta['min']->getSize()]);
        self::assertSame([6, -5], [$delta['max']->getBase(), $delta['max']->getSize()]);
    }

    /**
     * Ходьба: от нуля исключительно до одного шага включительно.
     *
     * @return void
     */
    public function testWalkRangeIsExclusiveAtZero(): void
    {
        $axis = new MovementAxisDistance(
            new DimensionalNode(new DimensionalNumber(0, 0)),
            new CurrentMovementStepNode(1),
            false,
            true,
        );

        self::assertFalse($this->bounds->allows($axis, new DimensionalNumber(0, 0), $this->context()));
        self::assertTrue($this->bounds->allows($axis, $this->step, $this->context()));
        self::assertFalse($this->bounds->allows(
            $axis,
            new DimensionalNumber(2, -5),
            $this->context(),
        ));
    }

    /**
     * Бег не принимает меньше шага и больше `2+Δ`.
     *
     * @return void
     */
    public function testRunAllowsOnlyInsideRange(): void
    {
        $axis = $this->runAxis();
        self::assertFalse($this->bounds->allows($axis, new DimensionalNumber(0, 0), $this->context()));
        self::assertTrue($this->bounds->allows($axis, $this->step, $this->context()));
        self::assertTrue($this->bounds->allows($axis, new DimensionalNumber(2, -5), $this->context()));
        self::assertFalse($this->bounds->allows($axis, new DimensionalNumber(3, -5), $this->context()));
        self::assertTrue($this->bounds->allows($axis, new DimensionalNumber(3, -5), $this->context(1)));
    }

    /**
     * Предел шага: карточка без формулы — null, с формулой — рост со сдвигом.
     *
     * @return void
     */
    public function testStepHeight(): void
    {
        $context = $this->context()->withHeight(new DimensionalNumber(10, -3));
        $walk = new MovementOperation([], [], null, null, null, false);
        self::assertNull($this->bounds->stepHeight($walk, $context));

        $careful = new MovementOperation(
            [],
            [],
            null,
            null,
            null,
            false,
            Formulas::dimensionalNode([
                'type' => 'change_size',
                'expression' => ['type' => 'height'],
                'size_delta' => -1,
            ]),
        );
        $limit = $this->bounds->stepHeight($careful, $context);
        self::assertNotNull($limit);
        self::assertSame([10, -4], [$limit->getBase(), $limit->getSize()]);
        self::assertSame(40, (new SceneUnits())->fromIpari($limit, 64));
    }

    /**
     * Бег: нижняя и верхняя границы.
     *
     * @return MovementAxisDistance Вилка.
     */
    private function runAxis(): MovementAxisDistance
    {
        return new MovementAxisDistance(
            new CurrentMovementStepNode(1),
            new SizeGapTimesStepNode('strength', 'weight', 2, 1),
            true,
            true,
        );
    }

    /**
     * Спринт: нижняя и верхняя границы.
     *
     * @return MovementAxisDistance Вилка.
     */
    private function sprintAxis(): MovementAxisDistance
    {
        return new MovementAxisDistance(
            new CurrentMovementStepNode(2),
            new SizeGapTimesStepNode('strength', 'weight', 4, 2),
            true,
            true,
        );
    }

    /**
     * Контекст с шагом персонажа.
     *
     * @param int $gap Разрыв размеров силы и веса.
     *
     * @return FormulaContext Контекст.
     */
    private function context(int $gap = 0): FormulaContext
    {
        $characteristics = [
            'strength' => new CharacteristicNumber(3, 0),
            'weight' => new CharacteristicNumber(3, 0),
        ];
        if ($gap > 0) {
            $characteristics['strength'] = new CharacteristicNumber(3, $gap);
        } elseif ($gap < 0) {
            $characteristics['weight'] = new CharacteristicNumber(3, -$gap);
        }

        return (new FormulaContext($characteristics))->withCurrentMovementStep($this->step);
    }
}
