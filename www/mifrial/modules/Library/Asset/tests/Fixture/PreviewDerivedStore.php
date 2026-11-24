<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Tests\Fixture;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Interface\Service\IFileDerivedStore;

/**
 * Системный вход File для тестов backfill.
 */
final class PreviewDerivedStore implements IFileDerivedStore
{
    /**
     * Владелец последнего вызова.
     *
     * @var int|null
     */
    public ?int $ownerId = null;

    /**
     * Куда копировали исходник.
     *
     * @var string|null
     */
    public ?string $copiedTo = null;

    /**
     * Создаёт заглушку.
     *
     * @param FileRecord $source Исходник.
     * @param FileRecord $derived Производная.
     *
     * @return void
     */
    public function __construct(
        private readonly FileRecord $source,
        private readonly FileRecord $derived,
    ) {
    }

    /**
     * Пишет байты в целевой файл.
     *
     * @param int $ownerId Владелец.
     * @param string $publicId Внешний id.
     * @param string $targetPath Назначение.
     *
     * @return FileRecord Исходник.
     */
    public function copyForOwner(int $ownerId, string $publicId, string $targetPath): FileRecord
    {
        $this->ownerId = $ownerId;
        $this->copiedTo = $targetPath;
        file_put_contents($targetPath, 'source');

        return $this->source;
    }

    /**
     * Отдаёт производную.
     *
     * @param int $ownerId Владелец.
     * @param string $sourcePublicId Внешний id исходника.
     * @param string $sourcePath Байты.
     * @param string $originalName Имя.
     *
     * @return FileRecord Производная.
     */
    public function storeDerivedForOwner(
        int $ownerId,
        string $sourcePublicId,
        string $sourcePath,
        string $originalName,
    ): FileRecord {
        $this->ownerId = $ownerId;

        return $this->derived;
    }
}
