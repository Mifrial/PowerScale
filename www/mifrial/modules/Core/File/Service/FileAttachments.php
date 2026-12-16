<?php

declare(strict_types=1);

namespace Mifrial\Core\File\Service;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Exception\FileDeniedException;
use Mifrial\Core\File\Exception\FileNotFoundException;
use Mifrial\Core\File\Interface\Service\IFileAttachments;
use Mifrial\Core\File\Repository\FileRepository;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * Привязка файла к сущности от имени текущего актора.
 */
final class FileAttachments implements IFileAttachments
{
    /**
     * Создаёт порт.
     *
     * @param IUserAccess $userAccess Guard.
     * @param FileRepository $fileRepository Строки файлов.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly FileRepository $fileRepository,
    ) {
    }

    /**
     * Возвращает активную строку файла своего актора.
     *
     * @param int $fileId Внутренний id.
     *
     * @return FileRecord Запись.
     *
     * @throws FileNotFoundException Если строки нет.
     * @throws FileDeniedException Если файл чужой или архивный.
     */
    public function requireOwnedActiveById(int $fileId): FileRecord
    {
        $requestActor = $this->userAccess->requireActor();
        $fileRecord = $this->fileRepository->getById($fileId);
        if ($fileRecord->getOwnerId() !== $requestActor->getUserId() || $fileRecord->isArchived()) {
            throw new FileDeniedException();
        }

        return $fileRecord;
    }
}
