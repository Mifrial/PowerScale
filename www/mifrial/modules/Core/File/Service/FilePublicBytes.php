<?php

declare(strict_types=1);

namespace Mifrial\Core\File\Service;

use Mifrial\Core\File\Exception\FileNotFoundException;
use Mifrial\Core\File\Interface\Service\IFilePublicBytes;
use Mifrial\Core\File\Interface\Service\IFileStorage;
use Mifrial\Core\File\Repository\FileRepository;

/**
 * Выдача байтов файла по внутреннему id без проверки актора.
 */
final class FilePublicBytes implements IFilePublicBytes
{
    /**
     * Создаёт порт.
     *
     * @param FileRepository $fileRepository Строки.
     * @param IFileStorage $fileStorage Диск.
     * @param FileByteEmitter $fileByteEmitter Отправитель.
     *
     * @return void
     */
    public function __construct(
        private readonly FileRepository $fileRepository,
        private readonly IFileStorage $fileStorage,
        private readonly FileByteEmitter $fileByteEmitter = new FileByteEmitter(),
    ) {
    }

    /**
     * Отдаёт байты активной неархивной строки или 404.
     *
     * @param int $fileId Внутренний id.
     * @param string|null $ifNoneMatch Заголовок клиента.
     *
     * @return void
     */
    public function emitActiveById(int $fileId, ?string $ifNoneMatch): void
    {
        try {
            $fileRecord = $this->fileRepository->getById($fileId);
        } catch (FileNotFoundException) {
            $this->emitNotFound();

            return;
        }

        if ($fileRecord->isArchived()) {
            $this->emitNotFound();

            return;
        }

        $this->fileByteEmitter->emit($fileRecord, $this->fileStorage, $ifNoneMatch);
    }

    /**
     * Отдаёт голый 404.
     *
     * @return void
     */
    public function emitNotFound(): void
    {
        $this->fileByteEmitter->emitError(404);
    }
}
