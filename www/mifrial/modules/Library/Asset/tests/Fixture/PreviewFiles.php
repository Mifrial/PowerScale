<?php

declare(strict_types=1);

namespace Mifrial\Library\Asset\Tests\Fixture;

use LogicException;
use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\File\Exception\FileStorageException;
use Mifrial\Core\File\Interface\Service\IFiles;

/**
 * Порт файлов для тестов превью: копирует байты и отдаёт производную.
 */
final class PreviewFiles implements IFiles
{
    /**
     * Куда копировали исходник.
     *
     * @var string|null
     */
    public ?string $copiedTo = null;

    /**
     * Имя записанной производной.
     *
     * @var string|null
     */
    public ?string $storedName = null;

    /**
     * Создаёт заглушку.
     *
     * @param FileRecord $source Исходник.
     * @param FileRecord $derived Производная.
     * @param bool $failCopy true — сбой хранилища.
     *
     * @return void
     */
    public function __construct(
        private readonly FileRecord $source,
        private readonly FileRecord $derived,
        private readonly bool $failCopy = false,
    ) {
    }

    /**
     * Не используется.
     *
     * @param string $publicId Внешний id.
     *
     * @return FileRecord Не возвращается.
     */
    public function requireReadable(string $publicId): FileRecord
    {
        throw new LogicException('requireReadable must not be used');
    }

    /**
     * Не используется.
     *
     * @param string $publicId Внешний id.
     *
     * @return FileRecord Не возвращается.
     */
    public function requireOwned(string $publicId): FileRecord
    {
        throw new LogicException('requireOwned must not be used');
    }

    /**
     * Не используется.
     *
     * @param string $publicId Внешний id.
     *
     * @return void Не возвращается.
     */
    public function archive(string $publicId): void
    {
        throw new LogicException('archive must not be used');
    }

    /**
     * Пишет байты в целевой файл.
     *
     * @param string $publicId Внешний id.
     * @param string $targetPath Назначение.
     *
     * @return FileRecord Исходник.
     *
     * @throws FileStorageException Если включён сбой.
     */
    public function copyOwnedTo(string $publicId, string $targetPath): FileRecord
    {
        if ($this->failCopy) {
            throw new FileStorageException('Cannot export a file');
        }

        $this->copiedTo = $targetPath;
        file_put_contents($targetPath, 'source');

        return $this->source;
    }

    /**
     * Запоминает имя производной.
     *
     * @param string $sourcePublicId Внешний id исходника.
     * @param string $sourcePath Байты.
     * @param string $originalName Имя.
     *
     * @return FileRecord Производная.
     */
    public function storeDerived(string $sourcePublicId, string $sourcePath, string $originalName): FileRecord
    {
        $this->storedName = $originalName;

        return $this->derived;
    }

    /**
     * Пустая проекция.
     *
     * @param array<int, int> $fileIds Id.
     *
     * @return array<int, string> Пусто.
     */
    public function activePublicIds(array $fileIds): array
    {
        return [];
    }

    /**
     * Пустая карта.
     *
     * @param array<int, int> $fileIds Id.
     *
     * @return array<int, FileRecord> Пусто.
     */
    public function activeFiles(array $fileIds): array
    {
        return [];
    }
}
