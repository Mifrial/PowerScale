<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Tests;

use Mifrial\Roleplay\Map\Exception\MapInvalidException;
use Mifrial\Roleplay\Map\Service\MapSaveFields;
use Mifrial\Roleplay\Map\Service\MapSaveGeometryFields;
use PHPUnit\Framework\TestCase;

/**
 * Геометрия снимка: запас за краем мира разрешён областям и лентам.
 */
final class MapSaveGeometryFieldsTest extends TestCase
{
    private MapSaveGeometryFields $geometry;

    /**
     * Свежий разбор.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->geometry = new MapSaveGeometryFields(new MapSaveFields());
    }

    /**
     * Без флага отрицательная координата — вне мира.
     *
     * @return void
     */
    public function testRejectsPointOutsideWorldByDefault(): void
    {
        $this->expectException(MapInvalidException::class);
        $this->expectExceptionMessage('path has an invalid point');

        $this->geometry->pointsValue(
            ['path' => [[-10, 20], [30, 40], [50, 60]]],
            'path',
            'path',
            3,
        );
    }

    /**
     * С флагом область или лента уходит за край и обрезается в просмотре.
     *
     * @return void
     */
    public function testAllowsNegativeCoordinatesForOverflow(): void
    {
        $points = $this->geometry->pointsValue(
            ['path' => [[-10, -20], [1300, 950], [50, 60]]],
            'path',
            'path',
            3,
            false,
            true,
        );

        self::assertSame([[-10, -20], [1300, 950], [50, 60]], $points);
    }

    /**
     * Даже с запасом координата остаётся в разумных пределах.
     *
     * @return void
     */
    public function testRejectsHugeCoordinateEvenWithOverflow(): void
    {
        $this->expectException(MapInvalidException::class);
        $this->expectExceptionMessage('path has an invalid point');

        $this->geometry->pointsValue(
            ['path' => [[0, 0], [20001, 0], [10, 10]]],
            'path',
            'path',
            3,
            false,
            true,
        );
    }
}
