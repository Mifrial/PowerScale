<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto;

/**
 * Изменение файла кадра в библиотеке ассетов.
 */
final class StandeeAssetChange
{
    /**
     * Собирает изменение.
     *
     * @param int $assetId Ассет.
     * @param string|null $previousPublicId Прежний файл при замене.
     * @param bool $created True, если ассет создан.
     *
     * @return void
     */
    public function __construct(
        private readonly int $assetId,
        private readonly ?string $previousPublicId,
        private readonly bool $created,
    ) {
    }

    /**
     * Ассет.
     *
     * @return int Id.
     */
    public function getAssetId(): int
    {
        return $this->assetId;
    }

    /**
     * Прежний файл.
     *
     * @return string|null Public id или null.
     */
    public function getPreviousPublicId(): ?string
    {
        return $this->previousPublicId;
    }

    /**
     * Ассет создан этим изменением.
     *
     * @return bool Флаг.
     */
    public function isCreated(): bool
    {
        return $this->created;
    }
}
