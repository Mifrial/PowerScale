<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Tests\Fixture;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Собирает строки файла для тестов превью.
 */
final class FileRecordFactory
{
    /**
     * Картинка с заданными размерами.
     *
     * @param int $id Внутренний id.
     * @param int $ownerId Владелец.
     * @param int $width Ширина.
     * @param int $height Высота.
     * @param bool $isArchived Архив.
     * @param bool $isDerived Производная.
     *
     * @return FileRecord Запись.
     */
    public static function image(
        int $id,
        int $ownerId,
        int $width,
        int $height,
        bool $isArchived = false,
        bool $isDerived = false,
    ): FileRecord {
        return FileRecord::fromNormalized([
            'id' => $id,
            'public_id' => str_pad((string) $id, 32, 'a', STR_PAD_LEFT),
            'owner_id' => $ownerId,
            'original_name' => 'tree.png',
            'mime' => 'image/png',
            'size' => 1024,
            'sha256' => str_repeat('b', 64),
            'storage_path' => 'test/tree-' . $id . '.png',
            'width' => $width,
            'height' => $height,
            'is_archived' => $isArchived,
            'is_derived' => $isDerived,
            'created_at' => DateTime::now(),
        ]);
    }
}
