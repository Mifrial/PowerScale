<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Dto;

/**
 * Страница библиотек карт.
 */
final class MapLibraryPage
{
    /**
     * Создаёт страницу.
     *
     * @param array<int, MapLibraryCatalogItem> $items Библиотеки.
     * @param int $total Всего.
     *
     * @return void
     */
    public function __construct(
        private readonly array $items,
        private readonly int $total,
    ) {
    }

    /**
     * Библиотеки страницы.
     *
     * @return array<int, MapLibraryCatalogItem> Библиотеки.
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * Всего библиотек.
     *
     * @return int Всего.
     */
    public function getTotal(): int
    {
        return $this->total;
    }
}
