<?php

declare(strict_types=1);

namespace Mifrial\Core\File\Interface\Service;

/**
 * Узкий порт байтов файла по внутреннему id без актора.
 *
 * Право на выдачу проверяет вызывающий модуль; сам порт не публикует HTTP.
 */
interface IFilePublicBytes
{
    /**
     * Отдаёт байты активной неархивной строки или голый 404.
     *
     * @param int $fileId Внутренний id файла.
     * @param string|null $ifNoneMatch Заголовок клиента.
     *
     * @return void
     */
    public function emitActiveById(int $fileId, ?string $ifNoneMatch): void;

    /**
     * Отдаёт голый 404.
     *
     * @return void
     */
    public function emitNotFound(): void;
}
