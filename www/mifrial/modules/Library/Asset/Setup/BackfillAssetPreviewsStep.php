<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Setup;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Interface\Service\IFiles;
use Mifrial\Core\Kernel\Exception\MifrialException;
use Mifrial\Core\Kernel\Interface\Service\ILogger;
use Mifrial\Core\Kernel\Interface\Service\ISetupStep;
use Mifrial\Library\Asset\Dto\AssetRecord;
use Mifrial\Library\Asset\Repository\AssetItemRepository;
use Mifrial\Library\Asset\Service\AssetPreviewService;

/**
 * Досчитывает превью у ассетов, созданных до появления `preview_file_id`.
 *
 * Шаг выполняется реестром setup один раз. Внутри прогона идёт курсором по
 * id: строки, получившие превью, выпадают из фильтра `preview_file_id IS NULL`.
 * Сбой одной строки не валит установку.
 */
final class BackfillAssetPreviewsStep implements ISetupStep
{
    private const PAGE_SIZE = 100;

    /**
     * Создаёт шаг.
     *
     * @param AssetItemRepository $itemRepository Строки ассетов.
     * @param AssetPreviewService $previewService Превью.
     * @param IFiles $files Файлы.
     * @param ILogger $logger Журнал.
     *
     * @return void
     */
    public function __construct(
        private readonly AssetItemRepository $itemRepository,
        private readonly AssetPreviewService $previewService,
        private readonly IFiles $files,
        private readonly ILogger $logger,
    ) {
    }

    /**
     * Стабильный id шага.
     *
     * @return string Ключ шага.
     */
    public function getId(): string
    {
        return 'Library/Asset:backfill.previews';
    }

    /**
     * Строит превью всем активным ассетам без него.
     *
     * @return void
     */
    public function run(): void
    {
        $afterId = 0;
        do {
            $records = $this->itemRepository->findWithoutPreviewAfter($afterId, self::PAGE_SIZE);
            foreach ($records as $assetRecord) {
                $afterId = max($afterId, $assetRecord->getId());
                $this->fillPreview($assetRecord);
            }
        } while (count($records) === self::PAGE_SIZE);
    }

    /**
     * Строит и сохраняет превью одного ассета.
     *
     * @param AssetRecord $assetRecord Строка ассета.
     *
     * @return void
     */
    private function fillPreview(AssetRecord $assetRecord): void
    {
        $fileId = $assetRecord->getFileId();
        $fileRecords = $this->files->activeFiles([$fileId]);
        $sourceRecord = $fileRecords[$fileId] ?? null;
        if (!$sourceRecord instanceof FileRecord || $sourceRecord->isDerived()) {
            return;
        }

        try {
            $previewRecord = $this->previewService->deriveForOwner(
                $sourceRecord,
                $sourceRecord->getOwnerId(),
            );
            if ($previewRecord instanceof FileRecord) {
                $this->itemRepository->updatePreview($assetRecord->getId(), $previewRecord->getId());
            }
        } catch (MifrialException $failure) {
            $this->logger->warning('Asset preview backfill failed', [
                'asset' => $assetRecord->getId(),
                'reason' => $failure->getMessage(),
            ]);
        }
    }
}
