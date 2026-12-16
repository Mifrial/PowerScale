<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto;

use Mifrial\Core\File\Dto\FileRecord;
use Mifrial\Core\Image\Dto\ImageFrame;

/**
 * Безопасная сводка файла картинки для публичного JSON карты.
 */
final class CardFileSummary
{
    /**
     * Создаёт сводку.
     *
     * @param int $id Внутренний id.
     * @param string $publicId Внешний id.
     * @param int|null $width Ширина.
     * @param int|null $height Высота.
     * @param ImageFrame|null $contentBox Видимая рамка.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly string $publicId,
        private readonly ?int $width,
        private readonly ?int $height,
        private readonly ?ImageFrame $contentBox,
    ) {
    }

    /**
     * Собирает сводку из строки файла.
     *
     * @param FileRecord $fileRecord Запись файла.
     *
     * @return self Сводка.
     */
    public static function fromFileRecord(FileRecord $fileRecord): self
    {
        return new self(
            $fileRecord->getId(),
            $fileRecord->getPublicId(),
            $fileRecord->getWidth(),
            $fileRecord->getHeight(),
            $fileRecord->getContentBox(),
        );
    }

    /**
     * Внутренний id.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * JSON-вид сводки без пути хранения.
     *
     * @return array{id: int, publicId: string, width: int|null, height: int|null, contentBox: array<string, int>|null} Поля.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'publicId' => $this->publicId,
            'width' => $this->width,
            'height' => $this->height,
            'contentBox' => $this->contentBox?->toArray(),
        ];
    }
}
