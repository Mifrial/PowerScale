<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameMovementSectors;
use PHPUnit\Framework\TestCase;

/**
 * Сектора направления относительно взгляда.
 */
final class GameMovementSectorsTest extends TestCase
{
    private GameMovementSectors $sectors;

    /**
     * Классификатор.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->sectors = new GameMovementSectors();
    }

    /**
     * Границы front 45° и flank 135°.
     *
     * @return void
     */
    public function testBoundaries(): void
    {
        self::assertSame(GameMovementSectors::FRONT, $this->sectors->classify(0.0, 0.0));
        self::assertSame(GameMovementSectors::FRONT, $this->sectors->classify(45.0, 0.0));
        self::assertSame(GameMovementSectors::FLANK, $this->sectors->classify(45.1, 0.0));
        self::assertSame(GameMovementSectors::FLANK, $this->sectors->classify(90.0, 0.0));
        self::assertSame(GameMovementSectors::FLANK, $this->sectors->classify(135.0, 0.0));
        self::assertSame(GameMovementSectors::REAR, $this->sectors->classify(135.1, 0.0));
        self::assertSame(GameMovementSectors::REAR, $this->sectors->classify(180.0, 0.0));
        self::assertSame(GameMovementSectors::REAR, $this->sectors->classify(-180.0, 0.0));
    }

    /**
     * Взгляд поворачивает сектор вместе с фигурой.
     *
     * @return void
     */
    public function testFacing(): void
    {
        self::assertSame(GameMovementSectors::FRONT, $this->sectors->classify(90.0, 90.0));
        self::assertSame(GameMovementSectors::REAR, $this->sectors->classify(270.0, 90.0));
        self::assertSame(GameMovementSectors::FLANK, $this->sectors->classify(180.0, 90.0));
    }

    /**
     * Переход через 0° не ломает кратчайшую разницу.
     *
     * @return void
     */
    public function testWrapsAroundZero(): void
    {
        self::assertSame(GameMovementSectors::FRONT, $this->sectors->classify(10.0, 350.0));
        self::assertSame(GameMovementSectors::FRONT, $this->sectors->classify(350.0, 10.0));
        self::assertSame(GameMovementSectors::FLANK, $this->sectors->classify(225.0, 0.0));
        self::assertSame(GameMovementSectors::REAR, $this->sectors->classify(200.0, 0.0));
    }

    /**
     * Разрешённые направления проверяются по сектору.
     *
     * @return void
     */
    public function testAllows(): void
    {
        self::assertTrue($this->sectors->allows(0.0, 0.0, ['front']));
        self::assertFalse($this->sectors->allows(90.0, 0.0, ['front']));
        self::assertTrue($this->sectors->allows(90.0, 0.0, ['front', 'flank']));
    }
}
