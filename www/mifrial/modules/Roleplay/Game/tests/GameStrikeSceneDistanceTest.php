<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Service\GameStrikeSceneGeometry;
use PHPUnit\Framework\TestCase;

/**
 * Чистая геометрия дистанции удара по сцене.
 */
final class GameStrikeSceneDistanceTest extends TestCase
{
    /**
     * Длина 3D-отрезка учитывает высоту.
     *
     * @return void
     */
    public function testLength3dCountsHeight(): void
    {
        $geometry = new GameStrikeSceneGeometry();

        self::assertSame(5.0, $geometry->length3d(3, 4, 0));
        self::assertSame(13.0, $geometry->length3d(3, 4, 12));
    }

    /**
     * Край-край вычитает оба радиуса и не уходит в минус.
     *
     * @return void
     */
    public function testEdgeSubtractsBothRadii(): void
    {
        $geometry = new GameStrikeSceneGeometry();

        self::assertSame(36.0, $geometry->edge(100.0, 32, 32));
        self::assertSame(0.0, $geometry->edge(64.0, 32, 32));
        self::assertSame(0.0, $geometry->edge(10.0, 32, 32));
    }

    /**
     * Дистанция округляется до целых единиц сцены.
     *
     * @return void
     */
    public function testUnitsRoundToSceneUnits(): void
    {
        $geometry = new GameStrikeSceneGeometry();

        self::assertSame(219, $geometry->units(218.84));
        self::assertSame(1, $geometry->units(0.5));
        self::assertSame(0, $geometry->units(0.4));
    }

    /**
     * Контактная зона поглощает край ближе четверти ипари.
     *
     * @return void
     */
    public function testStrikeUnitsClampsContactBand(): void
    {
        $geometry = new GameStrikeSceneGeometry();

        self::assertSame(0, $geometry->strikeUnits(15.4, 64));
        self::assertSame(0, $geometry->strikeUnits(7.4, 32));
        self::assertSame(16, $geometry->strikeUnits(16.0, 64));
        self::assertSame(8, $geometry->strikeUnits(8.0, 32));
        self::assertSame(100, $geometry->strikeUnits(100.0, 64));
    }

    /**
     * Дистанция уходит в условиях парой ipari/literal.
     *
     * @return void
     */
    public function testDistanceValueUsesLiteralPair(): void
    {
        $geometry = new GameStrikeSceneGeometry();

        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'literal', 'value' => ['base' => 15, 'size' => -5]]],
            $geometry->distanceValue(30, 64),
        );
        self::assertSame(
            ['type' => 'ipari', 'value' => ['type' => 'literal', 'value' => ['base' => 0, 'size' => 0]]],
            $geometry->distanceValue(0, 64),
        );
    }
}
