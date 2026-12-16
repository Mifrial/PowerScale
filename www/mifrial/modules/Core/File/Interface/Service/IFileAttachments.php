<?php

declare(strict_types=1);

namespace Mifrial\Core\File\Interface\Service;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Exception\FileDeniedException;
use Mifrial\Core\File\Exception\FileNotFoundException;

/**
 * Узкий порт привязки активного файла актора к сущности.
 */
interface IFileAttachments
{
    /**
     * Возвращает активную строку файла, принадлежащую текущему актору.
     *
     * @param int $fileId Внутренний id файла.
     *
     * @return FileRecord Своя активная запись.
     *
     * @throws FileNotFoundException Если строки нет.
     * @throws FileDeniedException Если файл чужой или архивный.
     */
    public function requireOwnedActiveById(int $fileId): FileRecord;
}
