<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto;

/**
 * Публичная библиотека в каталоге.
 */
final class MapLibraryCatalogItem
{
    /**
     * Собирает элемент каталога.
     *
     * @param MapLibraryRecord $library Библиотека.
     * @param string $ownerName Подпись владельца.
     * @param int $mapCount Видимых карт.
     *
     * @return void
     */
    public function __construct(
        private readonly MapLibraryRecord $library,
        private readonly string $ownerName,
        private readonly int $mapCount,
    ) {
    }

    /**
     * Библиотека.
     *
     * @return MapLibraryRecord Библиотека.
     */
    public function getLibrary(): MapLibraryRecord
    {
        return $this->library;
    }

    /**
     * Подпись владельца.
     *
     * @return string Имя.
     */
    public function getOwnerName(): string
    {
        return $this->ownerName;
    }

    /**
     * Число видимых карт.
     *
     * @return int Карты.
     */
    public function getMapCount(): int
    {
        return $this->mapCount;
    }
}
