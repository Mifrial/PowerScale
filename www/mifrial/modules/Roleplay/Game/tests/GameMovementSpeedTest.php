<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameMovementSpeed;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use PHPUnit\Framework\TestCase;

/**
 * Скорость из дистанции, ОД и шага.
 */
final class GameMovementSpeedTest extends TestCase
{
    private GameMovementSpeed $speed;

    /**
     * Вычислитель.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->speed = new GameMovementSpeed();
    }

    /**
     * Целые шаги за ОД.
     *
     * @return void
     */
    public function testCountsWholeStepsPerActionPoint(): void
    {
        $speed = $this->speed->fromMovement(
            new DimensionalNumber(6, 0),
            2,
            'front',
            new DimensionalNumber(1, 0),
        );

        self::assertSame(3, $speed->getStepsPerActionPoint());
        self::assertSame('front', $speed->getDirection());
        self::assertSame(6, $speed->getDistance()->getBase());
        self::assertSame(2, $speed->getActionPoints());
        self::assertSame(1, $speed->getStep()->getBase());
    }

    /**
     * Дробный шаг: дистанция и шаг остаются размерными.
     *
     * @return void
     */
    public function testCountsFractionalStep(): void
    {
        $speed = $this->speed->fromMovement(
            new DimensionalNumber(2, 0),
            1,
            'front',
            new DimensionalNumber(1, -1),
        );

        self::assertSame(4, $speed->getStepsPerActionPoint());
        self::assertSame(-1, $speed->getStep()->getSize());
    }

    /**
     * Остаток отбрасывается вниз по точной дистанции.
     *
     * @return void
     */
    public function testFloorsExactDistance(): void
    {
        $speed = $this->speed->fromMovement(
            new DimensionalNumber(5, 0),
            2,
            'front',
            new DimensionalNumber(2, 0),
        );

        self::assertSame(1, $speed->getStepsPerActionPoint());
    }

    /**
     * Движение меньше шага и деление на ноль ОД дают нуль.
     *
     * @return void
     */
    public function testZeroWithoutPositiveMovement(): void
    {
        self::assertSame(0, $this->speed->fromMovement(
            new DimensionalNumber(1, 0),
            1,
            'front',
            new DimensionalNumber(2, 0),
        )->getStepsPerActionPoint());
        self::assertSame(0, $this->speed->fromMovement(
            new DimensionalNumber(3, 0),
            0,
            'front',
            new DimensionalNumber(1, 0),
        )->getStepsPerActionPoint());
        self::assertSame(0, $this->speed->fromMovement(
            new DimensionalNumber(3, 0),
            1,
            'front',
            new DimensionalNumber(0, 0),
        )->getStepsPerActionPoint());
    }

    /**
     * Сырая и производная формы.
     *
     * @return void
     */
    public function testRawAndDerivedShapes(): void
    {
        $speed = $this->speed->fromMovement(
            new DimensionalNumber(3, 0),
            1,
            'front',
            new DimensionalNumber(1, 0),
        );

        self::assertSame([
            'distance' => ['base' => 3, 'size' => 0],
            'actionPoints' => 1,
            'direction' => 'front',
            'step' => ['base' => 1, 'size' => 0],
            'stepsPerActionPoint' => 3,
        ], $speed->toRaw());
        self::assertSame(
            ['direction' => 'front', 'stepsPerActionPoint' => 3],
            $speed->toDerived(),
        );
        self::assertSame(0, $this->speed->zero()->getStepsPerActionPoint());
        self::assertNull($this->speed->zero()->getDirection());
    }
}
