<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Scene\Tests;

use Mifrial\Roleplay\Scene\Service\SceneContour;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;
use PHPUnit\Framework\TestCase;

/**
 * Плоская геометрия сцены: вписывание и пересечение круга с shape.
 */
final class SceneGeometryTest extends TestCase
{
    /**
     * Прямоугольник вмещает круг до касания сторон.
     *
     * @return void
     */
    public function testRectContainsCircle(): void
    {
        $geometry = new SceneGeometry(new SceneContour());
        $rect = ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100];

        self::assertTrue($geometry->containsCircle($rect, 50, 50, 10));
        self::assertTrue($geometry->containsCircle($rect, 90, 50, 10));
        self::assertFalse($geometry->containsCircle($rect, 95, 50, 10));
        self::assertFalse($geometry->containsCircle($rect, 50, 50, 60));
    }

    /**
     * Полигон вмещает круг только целиком.
     *
     * @return void
     */
    public function testPolygonContainsCircle(): void
    {
        $geometry = new SceneGeometry(new SceneContour());
        $polygon = [
            'type' => 'polygon',
            'points' => [[0, 0], [100, 0], [100, 100], [0, 100]],
        ];

        self::assertTrue($geometry->containsCircle($polygon, 50, 50, 10));
        self::assertTrue($geometry->containsCircle($polygon, 50, 90, 10));
        self::assertFalse($geometry->containsCircle($polygon, 50, 95, 10));
        self::assertFalse($geometry->containsCircle($polygon, 150, 50, 1));
    }

    /**
     * Ручки Безье расширяют контур до фактической кривой.
     *
     * @return void
     */
    public function testPolygonHandlesExpandContour(): void
    {
        $geometry = new SceneGeometry(new SceneContour());
        $straight = [
            'type' => 'polygon',
            'points' => [[0, 0], [100, 0], [50, 100]],
        ];
        $curved = $straight + ['handles' => [
            ['in' => [0, 0], 'out' => [0, 0]],
            ['in' => [0, 0], 'out' => [50, 0]],
            ['in' => [50, 0], 'out' => [0, 0]],
        ]];

        self::assertFalse($geometry->containsCircle($straight, 105, 50, 0));
        self::assertTrue($geometry->containsCircle($curved, 105, 50, 0));
    }

    /**
     * Круг пересекает прямоугольник и круг.
     *
     * @return void
     */
    public function testCircleTouchesShapes(): void
    {
        $geometry = new SceneGeometry(new SceneContour());
        $rect = ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100];
        $circle = ['type' => 'circle', 'cx' => 100, 'cy' => 0, 'r' => 10];

        self::assertTrue($geometry->circleTouches($rect, 50, 50, 5));
        self::assertTrue($geometry->circleTouches($rect, 105, 50, 10));
        self::assertFalse($geometry->circleTouches($rect, 120, 50, 10));
        self::assertTrue($geometry->circleTouches($circle, 110, 0, 10));
        self::assertFalse($geometry->circleTouches($circle, 125, 0, 10));
    }

    /**
     * Стена-полоса и полигон учитывают толщину и сторону.
     *
     * @return void
     */
    public function testWallAndPolygonTouch(): void
    {
        $geometry = new SceneGeometry(new SceneContour());
        $wall = ['type' => 'wall', 'points' => [[0, 0], [100, 0]], 'width' => 10];
        $polygon = [
            'type' => 'polygon',
            'points' => [[0, 0], [100, 0], [100, 100], [0, 100]],
        ];

        self::assertTrue($geometry->circleTouches($wall, 50, 8, 5));
        self::assertFalse($geometry->circleTouches($wall, 50, 20, 5));
        self::assertTrue($geometry->circleTouches($polygon, 50, 50, 5));
        self::assertTrue($geometry->circleTouches($polygon, 103, 50, 5));
        self::assertFalse($geometry->circleTouches($polygon, 110, 50, 5));
    }
}
