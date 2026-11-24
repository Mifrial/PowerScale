<?php

declare(strict_types=1);

namespace Mifrial\Core\File\Service;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Exception\FileDeniedException;
use Mifrial\Core\File\Interface\Service\IFileDerivedStore;
use Mifrial\Core\File\Interface\Service\IFileStorage;
use Mifrial\Core\File\Repository\FileRepository;

/**
 * Производные от имени явно заданного владельца для setup/data-шагов.
 */
final class FileDerivedService implements IFileDerivedStore
{
    /**
     * Создаёт сервис.
     *
     * @param FileRepository $fileRepository Строки файлов.
     * @param IFileStorage $fileStorage Диск.
     * @param FileIntake $fileIntake Приём готовых байтов.
     *
     * @return void
     */
    public function __construct(
        private readonly FileRepository $fileRepository,
        private readonly IFileStorage $fileStorage,
        private readonly FileIntake $fileIntake,
    ) {
    }

    /**
     * Копирует байты активного файла владельца.
     *
     * @param int $ownerId Ожидаемый владелец исходника.
     * @param string $publicId Внешний id файла.
     * @param string $targetPath Абсолютный путь назначения.
     *
     * @return FileRecord Исходная запись.
     *
     * @throws FileDeniedException Если файл чужой или архивный.
     */
    public function copyForOwner(int $ownerId, string $publicId, string $targetPath): FileRecord
    {
        $fileRecord = $this->requireOwnedActive($ownerId, $publicId);
        $this->fileStorage->exportTo($fileRecord->getStoragePath(), $targetPath);

        return $fileRecord;
    }

    /**
     * Кладёт готовые байты производной владельца.
     *
     * @param int $ownerId Владелец исходника и производной.
     * @param string $sourcePublicId Внешний id исходника.
     * @param string $sourcePath Абсолютный путь к готовым байтам.
     * @param string $originalName Имя строки; пусто — имя исходника.
     *
     * @return FileRecord Новая строка.
     *
     * @throws FileDeniedException Если исходник чужой или архивный.
     */
    public function storeDerivedForOwner(
        int $ownerId,
        string $sourcePublicId,
        string $sourcePath,
        string $originalName,
    ): FileRecord {
        $sourceRecord = $this->requireOwnedActive($ownerId, $sourcePublicId);
        $name = $originalName !== '' ? $originalName : $sourceRecord->getOriginalName();

        return $this->fileIntake->insertDerived($ownerId, $sourcePath, $name);
    }

    /**
     * Активная строка указанного владельца.
     *
     * @param int $ownerId Ожидаемый владелец.
     * @param string $publicId Внешний id.
     *
     * @return FileRecord Запись.
     *
     * @throws FileDeniedException Если файла нет, он чужой или архивный.
     */
    private function requireOwnedActive(int $ownerId, string $publicId): FileRecord
    {
        $fileRecord = $this->fileRepository->findByPublicId($publicId);
        if (
            !$fileRecord instanceof FileRecord
            || $fileRecord->getOwnerId() !== $ownerId
            || $fileRecord->isArchived()
        ) {
            throw new FileDeniedException();
        }

        return $fileRecord;
    }
}
