<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Roleplay\Game\Service\ElementKind\DeployZoneElementProps;
use Mifrial\Roleplay\Game\Service\ElementKind\GameElementKindPolicy;
use Mifrial\Roleplay\Scene\Exception\SceneInvalidException;
use Mifrial\Roleplay\Scene\Service\ElementKind\DecorElementProps;
use Mifrial\Roleplay\Scene\Service\ElementKind\LocationElementKindPolicy;
use Mifrial\Roleplay\Scene\Service\ElementKind\MarkerElementProps;
use Mifrial\Roleplay\Scene\Service\ElementKind\ObstacleElementProps;
use Mifrial\Roleplay\Scene\Service\ElementKind\OpeningElementProps;
use Mifrial\Roleplay\Scene\Service\ElementKind\SupportElementProps;
use Mifrial\Roleplay\Scene\Service\ElementKind\TerrainElementProps;
use Mifrial\Roleplay\Scene\Service\SceneElementShapeValues;
use Mifrial\Roleplay\Scene\Service\SceneSaveFields;
use Mifrial\Roleplay\Scene\Service\SceneSaveFileResolver;
use PHPUnit\Framework\TestCase;

/**
 * Игровая политика элементов: базовые kind’ы локации и `deploy_zone`.
 */
final class GameElementKindPolicyTest extends TestCase
{
    /**
     * Игра добавляет зону к локационным типам.
     *
     * @return void
     */
    public function testListsLocationKindsPlusDeployZone(): void
    {
        self::assertSame(
            ['support', 'obstacle', 'opening', 'terrain', 'decor', 'marker', 'deploy_zone'],
            $this->policy()->getKinds(),
        );
    }

    /**
     * Зона допускает полигон и прямоугольник, базовые типы не меняются.
     *
     * @return void
     */
    public function testZoneAllowsPolygonAndRect(): void
    {
        $policy = $this->policy();

        self::assertSame(['polygon', 'rect'], $policy->getShapes('deploy_zone'));
        self::assertSame(['point'], $policy->getShapes('marker'));
        self::assertSame([], $policy->getShapes('unknown'));
    }

    /**
     * Произвольное препятствие сохраняет признак подъёма и скорость верха.
     *
     * @return void
     */
    public function testObstacleKeepsClimbableAndSpeed(): void
    {
        $result = $this->policy()->normalize(
            'obstacle',
            ['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100],
            ['height' => 60, 'climbable' => true, 'speed' => 70],
            'elements[0].props',
        );

        self::assertSame(60, $result['props']['height']);
        self::assertTrue($result['props']['climbable']);
        self::assertSame(70, $result['props']['speed']);
    }

    /**
     * Подпись и цвет зоны нормализуются.
     *
     * @return void
     */
    public function testNormalizesZoneProps(): void
    {
        $result = $this->policy()->normalize(
            'deploy_zone',
            ['type' => 'rect', 'x' => 0, 'y' => 0, 'width' => 10, 'height' => 10],
            ['label' => 'East', 'color' => '#00ffaa', 'sortOrder' => 3],
            'elements[0].props',
        );

        self::assertSame(['label' => 'East', 'color' => '#00FFAA'], $result['props']);
        self::assertNull($result['assetFileId']);
    }

    /**
     * Без цвета у зоны остаётся только подпись.
     *
     * @return void
     */
    public function testZoneWithoutColorKeepsLabel(): void
    {
        $result = $this->policy()->normalize(
            'deploy_zone',
            ['type' => 'polygon', 'points' => [[0, 0], [10, 0], [10, 10]]],
            ['label' => 'West'],
            'elements[0].props',
        );

        self::assertSame(['label' => 'West'], $result['props']);
    }

    /**
     * Цвет зоны обязан быть `#RRGGBB`.
     *
     * @return void
     */
    public function testZoneRejectsBadColor(): void
    {
        $this->expectException(SceneInvalidException::class);

        $this->policy()->normalize(
            'deploy_zone',
            ['type' => 'rect', 'x' => 0, 'y' => 0, 'width' => 10, 'height' => 10],
            ['color' => 'blue'],
            'elements[0].props',
        );
    }

    /**
     * Базовые типы нормализует политика локации.
     *
     * @return void
     */
    public function testBaseKindGoesThroughLocationPolicy(): void
    {
        $result = $this->policy()->normalize(
            'marker',
            ['type' => 'point', 'x' => 1, 'y' => 2],
            ['role' => 'loot', 'label' => 'Chest'],
            'elements[0].props',
        );

        self::assertSame(['role' => 'loot', 'label' => 'Chest'], $result['props']);
    }

    /**
     * Неизвестный тип по-прежнему отвергается.
     *
     * @return void
     */
    public function testRejectsUnknownKind(): void
    {
        $this->expectException(SceneInvalidException::class);

        $this->policy()->normalize('portal', ['type' => 'point'], [], 'elements[0].props');
    }

    /**
     * Политика игры поверх реальной политики локации.
     *
     * @return GameElementKindPolicy Политика.
     */
    private function policy(): GameElementKindPolicy
    {
        $fields = new SceneSaveFields();
        $files = new SceneSaveFileResolver($this->files());
        $shapes = new SceneElementShapeValues();
        $base = new LocationElementKindPolicy(
            new SupportElementProps($fields),
            new ObstacleElementProps($fields),
            new OpeningElementProps($fields),
            new TerrainElementProps($fields, $files),
            new DecorElementProps($fields, $files, $shapes),
            new MarkerElementProps($fields),
        );

        return new GameElementKindPolicy($base, new DeployZoneElementProps($fields));
    }

    /**
     * Порт файлов, который не должен вызываться без ассета.
     *
     * @return IFiles Порт.
     */
    private function files(): IFiles
    {
        return new class () implements IFiles {
            public function requireReadable(string $publicId): never
            {
                throw new \RuntimeException('unexpected file read');
            }

            public function requireOwned(string $publicId): never
            {
                throw new \RuntimeException('unexpected file read');
            }

            public function archive(string $publicId): never
            {
                throw new \RuntimeException('unexpected file archive');
            }

            public function copyOwnedTo(string $publicId, string $targetPath): never
            {
                throw new \RuntimeException('unexpected file copy');
            }

            public function storeDerived(string $sourcePublicId, string $sourcePath, string $originalName): never
            {
                throw new \RuntimeException('unexpected file store');
            }

            /**
             * @param array<int, int> $fileIds
             *
             * @return array<int, string>
             */
            public function activePublicIds(array $fileIds): array
            {
                return [];
            }

            /**
             * @param array<int, int> $fileIds
             *
             * @return array<int, FileRecord>
             */
            public function activeFiles(array $fileIds): array
            {
                return [];
            }
        };
    }
}
