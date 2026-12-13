<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Service;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Library\Asset\Dto\AssetRecord;
use Mifrial\Library\Asset\Exception\AssetException;
use Mifrial\Library\Asset\Interface\Service\IAssetLookup;
use Mifrial\Library\Asset\Repository\AssetCollectionRepository;
use Mifrial\Library\Asset\Repository\AssetItemRepository;

/**
 * Ассеты для потребителей: адреса файлов и `meta` по id.
 */
final class AssetLookupService implements IAssetLookup
{
    /**
     * Создаёт сервис.
     *
     * @param AssetItemRepository $itemRepository Строки ассетов.
     * @param AssetCollectionRepository $collectionRepository Строки коллекций.
     * @param AssetFileResolver $fileResolver Файлы ассетов.
     *
     * @return void
     */
    public function __construct(
        private readonly AssetItemRepository $itemRepository,
        private readonly AssetCollectionRepository $collectionRepository,
        private readonly AssetFileResolver $fileResolver,
    ) {
    }

    /**
     * Ассеты по внутренним id.
     *
     * @param array<int, int> $assetIds Внутренние id.
     *
     * @return array<int, array{
     *     id: int,
     *     collectionModule: string,
     *     collectionCode: string,
     *     filePublicId: string|null,
     *     previewPublicId: string|null,
     *     width: int|null,
     *     height: int|null,
     *     meta: array<string, mixed>,
     *     isShared: bool,
     *     ownerId: int|null,
     *     isArchived: bool
     * }> id → данные ассета.
     */
    public function findByIds(array $assetIds): array
    {
        $records = [];
        $fileIds = [];
        foreach (array_unique($assetIds) as $assetId) {
            try {
                $record = $this->itemRepository->getById($assetId);
            } catch (AssetException) {
                continue;
            }

            $records[$record->getId()] = $record;
            $fileIds[] = $record->getFileId();
            if ($record->getPreviewFileId() !== null) {
                $fileIds[] = $record->getPreviewFileId();
            }
        }

        $fileRecords = $this->fileResolver->findPageFiles($fileIds);
        $collections = [];
        $views = [];
        foreach ($records as $assetId => $record) {
            $collectionId = $record->getCollectionId();
            if (!isset($collections[$collectionId])) {
                $collections[$collectionId] = $this->collectionRepository->getById($collectionId);
            }

            $collectionRecord = $collections[$collectionId];
            $previewFileId = $record->getPreviewFileId();
            $views[$assetId] = $this->view(
                $record,
                $collectionRecord->getModule(),
                $collectionRecord->getCode(),
                $fileRecords[$record->getFileId()] ?? null,
                $previewFileId === null ? null : ($fileRecords[$previewFileId] ?? null),
            );
        }

        return $views;
    }

    /**
     * Ассеты коллекции с указанными `meta.code`.
     *
     * @param string $collectionModule Владелец коллекции.
     * @param string $collectionCode Код коллекции.
     * @param array<int, string> $codes Коды ассетов.
     * @param int|null $ownerId Владелец личной части или null — только общие.
     *
     * @return array<int, array{
     *     id: int,
     *     code: string,
     *     name: string,
     *     collectionModule: string,
     *     collectionCode: string,
     *     filePublicId: string|null,
     *     previewPublicId: string|null,
     *     width: int|null,
     *     height: int|null,
     *     meta: array<string, mixed>,
     *     isShared: bool,
     *     ownerId: int|null,
     *     isArchived: bool
     * }> Список ассетов.
     */
    public function findByCodes(
        string $collectionModule,
        string $collectionCode,
        array $codes,
        ?int $ownerId = null,
    ): array {
        $wanted = array_fill_keys(
            array_values(array_unique(array_filter($codes, static fn (string $code): bool => $code !== ''))),
            true,
        );
        if ($wanted === []) {
            return [];
        }

        try {
            $collection = $this->collectionRepository->getActiveByModuleAndCode($collectionModule, $collectionCode);
            $records = $this->itemRepository->findByCollection($collection->getId());
        } catch (AssetException) {
            return [];
        }

        $byCode = [];
        foreach ($records as $record) {
            if (!$record->isShared() && ($ownerId === null || $record->getOwnerId() !== $ownerId)) {
                continue;
            }

            $code = $record->getMeta()['code'] ?? null;
            if (!is_string($code) || !isset($wanted[$code])) {
                continue;
            }
            // Личный ассет владельца важнее общего с тем же кодом.
            $existing = $byCode[$code] ?? null;
            if ($existing !== null && !($existing->isShared() && !$record->isShared())) {
                continue;
            }

            $byCode[$code] = $record;
        }

        if ($byCode === []) {
            return [];
        }

        $fileIds = [];
        foreach ($byCode as $record) {
            $fileIds[] = $record->getFileId();
            if ($record->getPreviewFileId() !== null) {
                $fileIds[] = $record->getPreviewFileId();
            }
        }

        $fileRecords = $this->fileResolver->findPageFiles($fileIds);

        $views = [];
        foreach ($byCode as $code => $record) {
            $previewFileId = $record->getPreviewFileId();
            $view = $this->view(
                $record,
                $collectionModule,
                $collectionCode,
                $fileRecords[$record->getFileId()] ?? null,
                $previewFileId === null ? null : ($fileRecords[$previewFileId] ?? null),
            );
            $views[] = ['code' => $code] + $view + ['name' => $record->getName()];
        }

        return $views;
    }

    /**
     * JSON-вид ассета для потребителя.
     *
     * @param AssetRecord $record Строка ассета.
     * @param string $module Владелец коллекции.
     * @param string $code Код коллекции.
     * @param FileRecord|null $fileRecord Файл.
     * @param FileRecord|null $previewRecord Превью.
     *
     * @return array<string, mixed> Вид.
     */
    private function view(
        AssetRecord $record,
        string $module,
        string $code,
        ?FileRecord $fileRecord,
        ?FileRecord $previewRecord,
    ): array {
        return [
            'id' => $record->getId(),
            'collectionModule' => $module,
            'collectionCode' => $code,
            'filePublicId' => $fileRecord?->getPublicId(),
            'previewPublicId' => $previewRecord?->getPublicId(),
            'width' => $fileRecord?->getWidth(),
            'height' => $fileRecord?->getHeight(),
            'meta' => $record->getMeta() ?? [],
            'isShared' => $record->isShared(),
            'ownerId' => $record->getOwnerId(),
            'isArchived' => $record->isArchived(),
        ];
    }
}
