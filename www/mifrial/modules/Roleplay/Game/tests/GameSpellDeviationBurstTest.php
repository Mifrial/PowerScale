<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameSpellDeviationBurst;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use PHPUnit\Framework\TestCase;

/**
 * Формула урона взрыва отклонения.
 */
final class GameSpellDeviationBurstTest extends TestCase
{
    /**
     * Дробная дистанция не округляется до целой до вычитания.
     *
     * @return void
     */
    public function testAmountKeepsFractionalDistance(): void
    {
        $amount = GameSpellDeviationBurst::amount(
            new DimensionalNumber(3, 0),
            new DimensionalNumber(151, -6),
            6,
        );

        self::assertSame(246, $amount->getBase());
        self::assertSame(-6, $amount->getSize());
        self::assertSame(3, $amount->toInteger());
    }

    /**
     * На краю радиуса урон нулевой.
     *
     * @return void
     */
    public function testAmountAtRadiusIsZero(): void
    {
        $amount = GameSpellDeviationBurst::amount(
            new DimensionalNumber(3, 0),
            new DimensionalNumber(3, 0),
            6,
        );

        self::assertSame(0, $amount->getBase());
        self::assertSame(0, $amount->getSize());
    }

    /**
     * Дистанция больше мощи даёт ноль, а не отрицательный урон.
     *
     * @return void
     */
    public function testAmountFloorsNegative(): void
    {
        $amount = GameSpellDeviationBurst::amount(
            new DimensionalNumber(2, 0),
            new DimensionalNumber(160, -6),
            6,
        );

        self::assertSame(0, $amount->getBase());
        self::assertSame(0, $amount->getSize());
    }
}
