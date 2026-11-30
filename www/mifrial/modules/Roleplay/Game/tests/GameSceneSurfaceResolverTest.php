<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Game\Dto\GameSceneElementRecord;
use Mifrial\Roleplay\Game\Service\GameSceneSurfaceResolver;
use Mifrial\Roleplay\Scene\Service\SceneContour;
use Mifrial\Roleplay\Scene\Service\SceneGeometry;
use PHPUnit\Framework\TestCase;

/**
 * Уровни поверхностей: настилы и верхушки предметов считаются одинаково.
 */
final class GameSceneSurfaceResolverTest extends TestCase
{
    /**
     * Стол даёт уровень на своей верхушке.
     *
     * @return void
     */
    public function testTableIsASurface(): void
    {
        $table = $this->element('obstacle', ['kind' => 'table', 'height' => 51, 'blocksMovement' => true]);
        $resolver = $this->resolver();

        self::assertSame(51, $resolver->walkableTop($table, 64));
        self::assertSame(51, $resolver->elevationAt([$table], 200, 200, 1, 64));
        self::assertNull($resolver->elevationAt([$table], 200, 200, 2, 64));
    }

    /**
     * Явный climbable включает верхушку произвольного предмета.
     *
     * @return void
     */
    public function testClimbableEnablesAnyObstacle(): void
    {
        $crate = $this->element('obstacle', ['kind' => 'my_new_crate', 'height' => 60, 'climbable' => true]);
        $resolver = $this->resolver();

        self::assertSame(60, $resolver->walkableTop($crate, 64));
        self::assertSame(60, $resolver->elevationAt([$crate], 200, 200, 1, 64));
    }

    /**
     * Высокий шкаф остаётся препятствием.
     *
     * @return void
     */
    public function testTallFurnitureIsNotWalkable(): void
    {
        $wardrobe = $this->element('obstacle', ['kind' => 'wardrobe', 'height' => 128]);

        self::assertNull($this->resolver()->walkableTop($wardrobe, 64));
    }

    /**
     * Явный climbable: false запрещает поверхность у мебели.
     *
     * @return void
     */
    public function testExplicitFalseDisablesClimb(): void
    {
        $table = $this->element('obstacle', ['kind' => 'table', 'height' => 51, 'climbable' => false]);

        self::assertNull($this->resolver()->walkableTop($table, 64));
    }

    /** Собирает запись элемента. */
    private function element(string $kind, array $props): GameSceneElementRecord
    {
        return GameSceneElementRecord::fromNormalized([
            'id' => 2,
            'board_id' => 1,
            'source_element_id' => null,
            'kind' => $kind,
            'shape' => ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 512, 'h' => 512],
            'props' => $props,
            'sort_order' => 1,
            'target_board_id' => null,
            'asset_file_id' => null,
            'created_at' => DateTime::fromUnix(0),
        ]);
    }

    /** Решатель с настоящей плоской геометрией. */
    private function resolver(): GameSceneSurfaceResolver
    {
        return new GameSceneSurfaceResolver(new SceneGeometry(new SceneContour()));
    }
}
