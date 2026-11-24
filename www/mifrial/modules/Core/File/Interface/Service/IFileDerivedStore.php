<?php

declare(strict_types=1);

namespace Mifrial\Core\File\Interface\Service;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Exception\FileDeniedException;

/**
 * Привилегированный вход File для setup/data-шагов: без текущего актора.
 *
 * Обычный HTTP-путь использует `IFiles`, где владелец — актор запроса.
 * Здесь владелец задан явно, поэтому порт нельзя вызывать из HTTP-слоя.
 */
interface IFileDerivedStore
{
    /**
     * Копирует байты активного файла указанного владельца.
     *
     * @param int $ownerId Ожидаемый владелец исходника.
     * @param string $publicId Внешний id файла.
     * @param string $targetPath Абсолютный путь назначения.
     *
     * @return FileRecord Исходная запись.
     *
     * @throws FileDeniedException Если файл чужой или архивный.
     */
    public function copyForOwner(int $ownerId, string $publicId, string $targetPath): FileRecord;

    /**
     * Кладёт готовые байты производной от имени указанного владельца.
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
    ): FileRecord;
}
