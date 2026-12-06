<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Tests;

use LogicException;
use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Roleplay\Map\Dto\MapDetail;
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
        self::assertArrayNotHasKey('front', $symbol['assetMeta']);
        // Действующий контур приходит из самого штампа.
        self::assertSame([[-10.0, 5.0], [10.0, 5.0], [0.0, 20.0]], $symbol['footprint']);
        self::assertSame([[-20.0, 10.0], [20.0, 10.0], [0.0, 30.0]], $symbol['front']);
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
            'front' => [[-20, 10], [20, 10], [0, 30]],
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
        return new class implements IFiles {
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
        return new class implements IAssetLookup {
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
                            'front' => [[-20, 10], [20, 10], [0, 30]],
                        ],
                        'isShared' => true,
                        'ownerId' => null,
                        'isArchived' => false,
                    ],
                ];
            }
        };
    }
}
