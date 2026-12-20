<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Tests;

use LogicException;
use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Roleplay\Map\Dto\MapAreaRecord;
use Mifrial\Roleplay\Map\Dto\MapDetail;
use Mifrial\Roleplay\Map\Dto\MapNodeRecord;
use Mifrial\Roleplay\Map\Dto\MapRecord;
use Mifrial\Roleplay\Map\Dto\MapSymbolRecord;
use Mifrial\Roleplay\Map\Service\MapViewAssembler;
use PHPUnit\Framework\TestCase;

/**
 * Проверка JSON-вида карты.
 */
final class MapViewAssemblerTest extends TestCase
{
    /**
     * Контуры-шаблоны ассета не дублируются в каждом штампе.
     *
     * @return void
     */
    public function testSymbolAssetMetaHasNoTemplateContours(): void
    {
        $assembler = new MapViewAssembler($this->files(), $this->assets());
        $detail = new MapDetail(
            $this->mapRecord(),
            [],
            [],
            [],
            [],
            [],
            [],
            [],
            [$this->symbolRecord()],
            true,
        );

        $view = $assembler->assembleDetail($detail);
        $symbol = $view['symbols'][0];

        self::assertSame('mountain', $symbol['assetMeta']['kind']);
        self::assertSame(120, $symbol['assetMeta']['size']);
        self::assertArrayNotHasKey('footprint', $symbol['assetMeta']);
        self::assertArrayNotHasKey('footprintHandles', $symbol['assetMeta']);
        self::assertArrayNotHasKey('front', $symbol['assetMeta']);
        self::assertArrayNotHasKey('frontHandles', $symbol['assetMeta']);
        self::assertArrayNotHasKey('trampledFootprint', $symbol['assetMeta']);
        self::assertArrayNotHasKey('trampledHandles', $symbol['assetMeta']);
        self::assertArrayNotHasKey('shadowFootprint', $symbol['assetMeta']);
        self::assertArrayNotHasKey('shadowHandles', $symbol['assetMeta']);
        // Действующий контур приходит из самого штампа.
        self::assertSame([[-10.0, 5.0], [10.0, 5.0], [0.0, 20.0]], $symbol['footprint']);
        self::assertSame(
            [
                ['in' => [-1.5, 0.0], 'out' => [1.5, 0.0]],
                ['in' => [0.0, 0.0], 'out' => [0.0, 0.0]],
                ['in' => [0.0, -2.5], 'out' => [0.0, 2.5]],
            ],
            $symbol['footprintHandles'],
        );
        self::assertSame([[-20.0, 10.0], [20.0, 10.0], [0.0, 30.0]], $symbol['front']);
        self::assertCount(3, $symbol['frontHandles']);
        self::assertSame([[-12.0, 4.0], [12.0, 4.0], [0.0, 24.0]], $symbol['trampledFootprint']);
        self::assertCount(3, $symbol['trampledHandles']);
        self::assertSame([[-14.0, 0.0], [14.0, 0.0], [2.0, 26.0]], $symbol['shadowFootprint']);
        self::assertCount(3, $symbol['shadowHandles']);
        self::assertTrue($symbol['trampled']);
    }

    /**
     * Публичное описание отдаётся без правки, секреты ведущего — нет.
     *
     * @return void
     */
    public function testIncludePublicInfoKeepsGmInfoHidden(): void
    {
        $assembler = new MapViewAssembler($this->files(), $this->assets());
        $detail = new MapDetail(
            $this->mapRecord(),
            [],
            [$this->nodeRecord()],
            [],
            [],
            [],
            [],
            [],
            [],
            false,
        );

        $readOnly = $assembler->assembleDetail($detail, [], true);
        self::assertSame('Public note', $readOnly['nodes'][0]['publicInfo']);
        self::assertArrayNotHasKey('gmInfo', $readOnly['nodes'][0]);

        $plain = $assembler->assembleDetail($detail);
        self::assertArrayNotHasKey('publicInfo', $plain['nodes'][0]);
        self::assertArrayNotHasKey('gmInfo', $plain['nodes'][0]);
    }

    /**
     * Спрайты засева отдаются только по запросу и только нужных кодов.
     *
     * @return void
     */
    public function testSpriteAssetsFollowAreaSeedingCodes(): void
    {
        $assembler = new MapViewAssembler($this->files(), $this->assets());
        $detail = new MapDetail(
            $this->mapRecord(),
            [],
            [],
            [],
            [$this->treeArea()],
            [],
            [],
            [],
            [],
            false,
        );

        $plain = $assembler->assembleDetail($detail);
        self::assertArrayNotHasKey('spriteAssets', $plain);

        $shared = $assembler->assembleDetail($detail, [], true, true);
        self::assertCount(1, $shared['spriteAssets']);
        self::assertSame('tree.broadleaf-01', $shared['spriteAssets'][0]['code']);
        self::assertSame('file-tree', $shared['spriteAssets'][0]['publicId']);
        self::assertSame(180, $shared['spriteAssets'][0]['meta']['size']);
    }

    /**
     * Лесная область с засевом.
     *
     * @return MapAreaRecord Запись.
     */
    private function treeArea(): MapAreaRecord
    {
        return MapAreaRecord::fromNormalized([
            'id' => 77,
            'map_id' => 4,
            'layer' => 'surface',
            'color' => '#3b6d2a',
            'stroke' => '',
            'stroke_width' => 1,
            'decor' => [
                'seeding' => [
                    'sprites' => [['code' => 'tree.broadleaf-01', 'share' => 100]],
                ],
            ],
            'speed' => 100,
            'label' => 'Лес',
            'node_id' => null,
            'sort_order' => 0,
            'group_id' => null,
        ]);
    }

    /**
     * Узел с публичным и ведущим описанием.
     *
     * @return MapNodeRecord Запись.
     */
    private function nodeRecord(): MapNodeRecord
    {
        return MapNodeRecord::fromNormalized([
            'id' => 12,
            'map_id' => 4,
            'name' => 'Мельница',
            'short_info' => 'У реки',
            'public_info' => 'Public note',
            'gm_info' => 'Secret note',
            'linked_map_id' => null,
            'icon' => 'mdi-home',
        ]);
    }

    /**
     * Карта для снимка.
     *
     * @return MapRecord Запись.
     */
    private function mapRecord(): MapRecord
    {
        return MapRecord::fromNormalized([
            'id' => 4,
            'owner_id' => 1,
            'name' => 'Аустан',
            'description' => '',
            'visibility' => 'private',
            'kind' => 'art',
            'fill_opacity' => 55,
            'folder_code' => '',
            'is_archived' => false,
            'version' => 1,
            'updated_by' => 1,
            'created_at' => DateTime::fromUnix(0),
            'updated_at' => DateTime::fromUnix(0),
        ]);
    }

    /**
     * Гора с обоими контурами.
     *
     * @return MapSymbolRecord Запись.
     */
    private function symbolRecord(): MapSymbolRecord
    {
        return MapSymbolRecord::fromNormalized([
            'id' => 1337,
            'map_id' => 4,
            'asset_id' => 25,
            'x' => 264,
            'y' => 880,
            'scale' => 133,
            'rotation' => 0,
            'mirror' => 'none',
            'sort_order' => 0,
            'footprint' => [[-10, 5], [10, 5], [0, 20]],
            'footprint_handles' => [
                ['in' => [-1.5, 0], 'out' => [1.5, 0]],
                ['in' => [0, 0], 'out' => [0, 0]],
                ['in' => [0, -2.5], 'out' => [0, 2.5]],
            ],
            'front' => [[-20, 10], [20, 10], [0, 30]],
            'front_handles' => [],
            'trampled_footprint' => [[-12, 4], [12, 4], [0, 24]],
            'trampled_handles' => [],
            'shadow_footprint' => [[-14, 0], [14, 0], [2, 26]],
            'shadow_handles' => [
                ['in' => [0, 0], 'out' => [0, 0]],
                ['in' => [0, 0], 'out' => [0, 0]],
                ['in' => [0, 0], 'out' => [0, 0]],
            ],
            'trampled' => true,
            'node_id' => null,
        ]);
    }

    /**
     * Порт файлов: в этом снимке нет подложек.
     *
     * @return IFiles Заглушка.
     */
    private function files(): IFiles
    {
        return new class () implements IFiles {
            /**
             * Не используется.
             *
             * @param string $publicId Внешний id.
             *
             * @return FileRecord Не возвращается.
             */
            public function requireReadable(string $publicId): FileRecord
            {
                throw new LogicException('requireReadable must not be used');
            }

            /**
             * Не используется.
             *
             * @param string $publicId Внешний id.
             *
             * @return FileRecord Не возвращается.
             */
            public function requireOwned(string $publicId): FileRecord
            {
                throw new LogicException('requireOwned must not be used');
            }

            /**
             * Не используется.
             *
             * @param string $publicId Внешний id.
             *
             * @return void Не возвращается.
             */
            public function archive(string $publicId): void
            {
                throw new LogicException('archive must not be used');
            }

            /**
             * Не используется.
             *
             * @param string $publicId Внешний id.
             * @param string $targetPath Назначение.
             *
             * @return FileRecord Не возвращается.
             */
            public function copyOwnedTo(string $publicId, string $targetPath): FileRecord
            {
                throw new LogicException('copyOwnedTo must not be used');
            }

            /**
             * Не используется.
             *
             * @param string $sourcePublicId Внешний id исходника.
             * @param string $sourcePath Байты.
             * @param string $originalName Имя.
             *
             * @return FileRecord Не возвращается.
             */
            public function storeDerived(string $sourcePublicId, string $sourcePath, string $originalName): FileRecord
            {
                throw new LogicException('storeDerived must not be used');
            }

            /**
             * Нет подложек.
             *
             * @param array<int, int> $fileIds Файлы.
             *
             * @return array<int, string> Пусто.
             */
            public function activePublicIds(array $fileIds): array
            {
                return [];
            }

            /**
             * Нет подложек.
             *
             * @param array<int, int> $fileIds Файлы.
             *
             * @return array<int, FileRecord> Пусто.
             */
            public function activeFiles(array $fileIds): array
            {
                return [];
            }
        };
    }

    /**
     * Ассеты штампов: в мете лежат шаблоны контуров.
     *
     * @return IAssetLookup Заглушка.
     */
    private function assets(): IAssetLookup
    {
        return new class () implements IAssetLookup {
            /**
             * Ассеты по id.
             *
             * @param array<int, int> $assetIds Идентификаторы.
             *
             * @return array<int, array<string, mixed>> Данные.
             */
            public function findByIds(array $assetIds): array
            {
                return [
                    25 => [
                        'id' => 25,
                        'collectionModule' => 'Roleplay/Map',
                        'collectionCode' => 'symbols',
                        'filePublicId' => 'file-25',
                        'previewPublicId' => null,
                        'meta' => [
                            'code' => 'mountain.peak-01',
                            'kind' => 'mountain',
                            'size' => 120,
                            'footprint' => [[-10, 5], [10, 5], [0, 20]],
                            'footprintHandles' => [['in' => [0, 0], 'out' => [0, 0]]],
                            'front' => [[-20, 10], [20, 10], [0, 30]],
                            'frontHandles' => [],
                            'trampledFootprint' => [[-12, 4], [12, 4], [0, 24]],
                            'trampledHandles' => [],
                            'shadowFootprint' => [[-14, 0], [14, 0], [2, 26]],
                            'shadowHandles' => [],
                        ],
                        'isShared' => true,
                        'ownerId' => null,
                        'isArchived' => false,
                    ],
                ];
            }

            /**
             * Ассеты дерева по кодам.
             *
             * @param string $collectionModule Модуль коллекции.
             * @param string $collectionCode Код коллекции.
             * @param array<int, string> $codes Коды.
             * @param int|null $ownerId Владелец.
             *
             * @return array<int, array<string, mixed>> Данные.
             */
            public function findByCodes(
                string $collectionModule,
                string $collectionCode,
                array $codes,
                ?int $ownerId = null,
            ): array {
                return [
                    [
                        'id' => 26,
                        'code' => 'tree.broadleaf-01',
                        'name' => 'Дуб',
                        'collectionModule' => $collectionModule,
                        'collectionCode' => $collectionCode,
                        'filePublicId' => 'file-tree',
                        'previewPublicId' => null,
                        'meta' => ['code' => 'tree.broadleaf-01', 'kind' => 'tree', 'size' => 180],
                        'isShared' => true,
                        'ownerId' => $ownerId,
                        'isArchived' => false,
                    ],
                ];
            }
        };
    }
}
