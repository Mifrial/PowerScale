<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameMovementSectors;
use Mifrial\Roleplay\Game\Service\GameSpellAreaGeometry;
use PHPUnit\Framework\TestCase;

/**
 * Геометрия конуса площадного заклинания.
 */
final class GameSpellAreaGeometryTest extends TestCase
{
    /**
     * Цель перед кастером попадает в конус.
     *
     * @return void
     */
    public function testFrontTargetIsInside(): void
    {
        $geometry = $this->geometry();

        self::assertTrue($geometry->isInside(0, 0, 0, 100, 0, 200));
        self::assertTrue($geometry->isInside(0, 0, 90, 0, 100, 200));
    }

    /**
     * Цель сбоку и сзади в конус не попадает.
     *
     * @return void
     */
    public function testSideAndRearTargetsAreOutside(): void
    {
        $geometry = $this->geometry();

        self::assertFalse($geometry->isInside(0, 0, 0, 0, 100, 200));
        self::assertFalse($geometry->isInside(0, 0, 0, -100, 0, 200));
    }

    /**
     * Граница полуугла 45° включена, чуть дальше — уже нет.
     *
     * @return void
     */
    public function testConeBoundaryIsFortyFiveDegrees(): void
    {
        $geometry = $this->geometry();

        self::assertTrue($geometry->isInside(0, 0, 0, 100, 100, 200));
        self::assertFalse($geometry->isInside(0, 0, 0, 100, 101, 200));
    }

    /**
     * Длина конуса ограничивает дальность.
     *
     * @return void
     */
    public function testLengthLimitsCone(): void
    {
        $geometry = $this->geometry();

        self::assertTrue($geometry->isInside(0, 0, 0, 100, 0, 100));
        self::assertFalse($geometry->isInside(0, 0, 0, 101, 0, 100));
    }

    /**
     * Точка в центре кастера считается попаданием.
     *
     * @return void
     */
    public function testCenterIsInside(): void
    {
        self::assertTrue($this->geometry()->isInside(10, 10, 0, 10, 10, 100));
    }

    /**
     * Геометрия с движением.
     *
     * @return GameSpellAreaGeometry Геометрия.
     */
    private function geometry(): GameSpellAreaGeometry
    {
        return new GameSpellAreaGeometry(new GameMovementSectors());
    }
}
