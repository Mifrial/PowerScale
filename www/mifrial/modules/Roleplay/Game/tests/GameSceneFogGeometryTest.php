<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Game\Dto\GameSceneBoardRecord;
use Mifrial\Roleplay\Game\Service\GameSceneFogGeometry;
use Mifrial\Roleplay\Game\Service\GameSceneFogOcclusion;
use Mifrial\Roleplay\Scene\Service\SceneContour;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;
use PHPUnit\Framework\TestCase;

/**
 * Геометрия тумана: круг, сектор, категории раскрытия и маски.
 */
final class GameSceneFogGeometryTest extends TestCase
{
    /**
     * Круг раскрашивает клетки в радиусе и не трогает дальние.
     *
     * @return void
     */
    public function testCircleMarksOnlyRadius(): void
    {
        $geometry = $this->geometry();
        $source = $this->source(5, 5, 0, 2, 'circle', 360, ['terrain']);
        $bytes = $geometry->terrainMask(10, 10, 1, [$source]);

        self::assertTrue($geometry->isCellVisible($bytes, 10, 10, 1, 5, 5));
        self::assertTrue($geometry->isCellVisible($bytes, 10, 10, 1, 6.5, 5.5));
        self::assertFalse($geometry->isCellVisible($bytes, 10, 10, 1, 9.5, 9.5));
    }

    /**
     * Сектор смотрит вперёд и не раскрывает заднюю половину.
     *
     * @return void
     */
    public function testSectorExcludesBackHalf(): void
    {
        $geometry = $this->geometry();
        $source = $this->source(5, 5, 0, 4, 'sector', 180, ['terrain']);
        $bytes = $geometry->terrainMask(10, 10, 1, [$source]);

        self::assertTrue($geometry->isCellVisible($bytes, 10, 10, 1, 8.5, 5.5));
        self::assertFalse($geometry->isCellVisible($bytes, 10, 10, 1, 1.5, 5.5));
    }

    /**
     * Сектор 270° оставляет слепой только заднюю дугу 90°.
     *
     * @return void
     */
    public function testSector270LeavesRearArcBlind(): void
    {
        $geometry = $this->geometry();
        $source = $this->source(10, 10, 0, 10, 'sector', 270, ['terrain']);

        self::assertTrue($geometry->isPointVisible([$source], 'terrain', 16, 10));
        self::assertTrue($geometry->isPointVisible([$source], 'terrain', 10, 16));
        self::assertFalse($geometry->isPointVisible([$source], 'terrain', 4, 10));
    }

    /**
     * Категории раскрытия независимы: объект не даёт карту, но даёт объекты.
     *
     * @return void
     */
    public function testRevealsSeparateTerrainAndObjects(): void
    {
        $geometry = $this->geometry();
        $source = $this->source(5, 5, 0, 4, 'circle', 360, ['objects']);
        $bytes = $geometry->terrainMask(10, 10, 1, [$source]);

        self::assertFalse($geometry->isCellVisible($bytes, 10, 10, 1, 5, 5));
        self::assertTrue($geometry->isPointVisible([$source], 'objects', 6, 5));
        self::assertFalse($geometry->isPointVisible([$source], 'creatures', 6, 5));
        self::assertFalse($geometry->isPointVisible([$source], 'terrain', 6, 5));
    }

    /**
     * Маски объединяются и переживают base64.
     *
     * @return void
     */
    public function testMasksMergeAndDecode(): void
    {
        $geometry = $this->geometry();
        $full = $geometry->fullMask(5, 3);
        $encoded = $geometry->encodeMask($full);
        $decoded = $geometry->decodeMask($encoded, strlen($full));
        $merged = $geometry->mergeMasks($decoded, $geometry->emptyMask(5, 3));

        self::assertSame($full, $merged);
        self::assertTrue($geometry->isCellVisible($merged, 5, 3, 1, 4.5, 2.5));
    }

    /**
     * Стена перекрывает клетки за собой, а не перед собой.
     *
     * @return void
     */
    public function testWallBlocksCellsBehindIt(): void
    {
        $geometry = $this->geometry();
        $source = $this->source(5, 5, 0, 6, 'circle', 360, ['terrain']);
        $wall = $this->obstacle(
            ['type' => 'rect', 'x' => 6, 'y' => 4, 'w' => 2, 'h' => 4],
            ['height' => 128, 'blocksVision' => true],
        );

        $bytes = $geometry->terrainMask(12, 10, 1, [$source], [$wall]);

        self::assertTrue($geometry->isCellVisible($bytes, 12, 10, 1, 5.5, 5.5));
        self::assertFalse($geometry->isCellVisible($bytes, 12, 10, 1, 8.5, 5.5));
        self::assertTrue($geometry->isPointVisible([$source], 'terrain', 5.5, 5.5, [$wall], 1));
        self::assertFalse($geometry->isPointVisible([$source], 'terrain', 8.5, 5.5, [$wall], 1));
    }

    /**
     * Высокий забор закрывает взгляд, низкий видно поверх него.
     *
     * @return void
     */
    public function testWallHeightComparesToEyeLevel(): void
    {
        $geometry = $this->geometry();
        $fence = $this->obstacle(
            ['type' => 'rect', 'x' => 6, 'y' => 4, 'w' => 2, 'h' => 4],
            ['height' => 48, 'blocksVision' => true],
        );
        $high = $this->source(5, 5, 0, 6, 'circle', 360, ['terrain'], 65.0);
        $low = $this->source(5, 5, 0, 6, 'circle', 360, ['terrain'], 40.0);

        self::assertTrue($geometry->isPointVisible([$high], 'terrain', 8.5, 5.5, [$fence], 1));
        self::assertFalse($geometry->isPointVisible([$low], 'terrain', 8.5, 5.5, [$fence], 1));
    }

    /**
     * Открытая дверь пропускает луч, закрытая — нет.
     *
     * @return void
     */
    public function testDoorBlocksOnlyWhenClosed(): void
    {
        $geometry = $this->geometry();
        $source = $this->source(5, 5, 0, 6, 'circle', 360, ['terrain']);
        $wall = $this->obstacle(
            ['type' => 'rect', 'x' => 6, 'y' => 4, 'w' => 2, 'h' => 4],
            ['height' => 128, 'blocksVision' => true],
        );
        $doorShape = ['type' => 'rect', 'x' => 6, 'y' => 4, 'w' => 2, 'h' => 4];
        $open = $this->opening($doorShape, ['kind' => 'door', 'state' => 'open', 'blocksVision' => true]);
        $closed = $this->opening($doorShape, ['kind' => 'door', 'state' => 'closed', 'blocksVision' => true]);

        self::assertTrue($geometry->isPointVisible([$source], 'terrain', 8.5, 5.5, [$wall, $open], 1));
        self::assertFalse($geometry->isPointVisible([$source], 'terrain', 8.5, 5.5, [$wall, $closed], 1));
    }

    /**
     * Окно пропускает луч только между подоконником и перемычкой.
     *
     * @return void
     */
    public function testWindowPassesOnlyWithinBand(): void
    {
        $geometry = $this->geometry();
        $wall = $this->obstacle(
            ['type' => 'rect', 'x' => 6, 'y' => 4, 'w' => 2, 'h' => 4],
            ['height' => 128, 'blocksVision' => true],
        );
        $window = $this->opening(
            ['type' => 'rect', 'x' => 6, 'y' => 4, 'w' => 2, 'h' => 4],
            ['kind' => 'window', 'sill' => 55, 'lintel' => 75, 'state' => 'closed', 'blocksVision' => false],
        );
        $atWindow = $this->source(5, 5, 0, 6, 'circle', 360, ['terrain'], 65.0);
        $below = $this->source(5, 5, 0, 6, 'circle', 360, ['terrain'], 40.0);

        self::assertTrue($geometry->isPointVisible([$atWindow], 'terrain', 8.5, 5.5, [$wall, $window], 1));
        self::assertFalse($geometry->isPointVisible([$below], 'terrain', 8.5, 5.5, [$wall, $window], 1));
    }

    /**
     * Сетка маски берётся из occupancy-клетки поля, а слишком большая
     * укрупняется до потолка.
     *
     * @return void
     */
    public function testGridUsesOccupancyCellAndCap(): void
    {
        $geometry = $this->geometry();
        $board = $this->board(640, 480, 16);
        self::assertSame(['width' => 40, 'height' => 30, 'cell' => 16], $geometry->grid($board));

        $huge = $geometry->grid($this->board(5120, 5120, 1));
        self::assertLessThanOrEqual(1048576, $huge['width'] * $huge['height']);
        self::assertSame(8, $huge['cell']);
        self::assertSame(640, $huge['width']);
    }

    /**
     * Разрешение сцены и клетка маски раздельны: окно с дефолтными
     * подоконником и перемычкой считается в единицах сцены, не в клетках.
     *
     * @return void
     */
    public function testWindowDefaultsUseSceneResolution(): void
    {
        $geometry = $this->geometry();
        $wall = $this->obstacle(
            ['type' => 'rect', 'x' => 6, 'y' => 4, 'w' => 2, 'h' => 4],
            ['height' => 128, 'blocksVision' => true],
        );
        $window = $this->opening(
            ['type' => 'rect', 'x' => 6, 'y' => 4, 'w' => 2, 'h' => 4],
            ['kind' => 'window', 'state' => 'closed', 'blocksVision' => false],
        );
        $source = $this->source(5, 5, 0, 6, 'circle', 360, ['terrain'], 65.0);
        $bytes = $geometry->terrainMask(12, 10, 1, [$source], [$wall, $window], 64);

        self::assertTrue($geometry->isCellVisible($bytes, 12, 10, 1, 8.5, 5.5));
    }

    /**
     * Проём вырезает из растра те же клетки стены, что были отмечены,
     * даже если стена не выровнена по границам occupancy-клеток.
     *
     * @return void
     */
    public function testOpeningClearsMisalignedWallAtOccupancyCell(): void
    {
        $geometry = $this->geometry();
        $wall = $this->obstacle(
            ['type' => 'rect', 'x' => 150, 'y' => 40, 'w' => 16, 'h' => 80],
            ['height' => 128, 'blocksVision' => true],
        );
        $window = $this->opening(
            ['type' => 'rect', 'x' => 150, 'y' => 40, 'w' => 16, 'h' => 80],
            ['kind' => 'window', 'sill' => 40, 'lintel' => 80, 'state' => 'closed', 'blocksVision' => false],
        );
        $source = $this->source(80, 88, 0, 200, 'circle', 360, ['terrain'], 65.0);
        $bytes = $geometry->terrainMask(20, 10, 16, [$source], [$wall, $window], 64);

        self::assertTrue($geometry->isCellVisible($bytes, 20, 10, 16, 216, 88));
    }

    /**
     * Поле с occupancy-клеткой.
     *
     * @param int $width Ширина в единицах.
     * @param int $height Высота в единицах.
     * @param int $occupancyCell Клетка occupancy.
     *
     * @return GameSceneBoardRecord Поле.
     */
    private function board(int $width, int $height, int $occupancyCell): GameSceneBoardRecord
    {
        return GameSceneBoardRecord::fromNormalized([
            'id' => 1,
            'scene_id' => 1,
            'source_board_id' => null,
            'name' => 'Ground',
            'sort_order' => 0,
            'base_file_id' => null,
            'base_file_width' => null,
            'base_file_height' => null,
            'bound_width' => $width,
            'bound_height' => $height,
            'occupancy_cell' => $occupancyCell,
            'z_quantum' => 16,
            'grid_step' => 32,
            'created_at' => DateTime::fromUnix(0),
        ]);
    }

    /**
     * Геометрия с перекрытиями.
     *
     * @return GameSceneFogGeometry Геометрия.
     */
    private function geometry(): GameSceneFogGeometry
    {
        return new GameSceneFogGeometry(new GameSceneFogOcclusion(
            new SceneGeometry(new SceneContour()),
            new SceneContour(),
        ));
    }

    /**
     * Элемент-преграда.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param array<string|int, mixed> $props Свойства.
     *
     * @return array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>} Элемент.
     */
    private function obstacle(array $shape, array $props): array
    {
        return ['kind' => 'obstacle', 'shape' => $shape, 'props' => $props];
    }

    /**
     * Проём.
     *
     * @param array<string|int, mixed> $shape Геометрия.
     * @param array<string|int, mixed> $props Свойства.
     *
     * @return array{kind: string, shape: array<string|int, mixed>, props: array<string|int, mixed>} Элемент.
     */
    private function opening(array $shape, array $props): array
    {
        return ['kind' => 'opening', 'shape' => $shape, 'props' => $props];
    }

    /**
     * Источник чувства.
     *
     * @param int $x Координата X.
     * @param int $y Координата Y.
     * @param int $facing Взгляд.
     * @param int $radius Радиус в единицах.
     * @param string $shape Форма.
     * @param int $angle Угол.
     * @param array<int, string> $reveals Категории.
     * @param float $eyeHeight Высота глаз.
     *
     * @return array<string, mixed> Источник.
     */
    private function source(
        int $x,
        int $y,
        int $facing,
        int $radius,
        string $shape,
        int $angle,
        array $reveals,
        float $eyeHeight = 65.0,
    ): array {
        return [
            'x' => $x,
            'y' => $y,
            'facing' => $facing,
            'radiusUnits' => $radius,
            'shape' => $shape,
            'angle' => $angle,
            'reveals' => $reveals,
            'eyeHeight' => $eyeHeight,
        ];
    }
}
