<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Standee\Dto;

/**
 * Страница наборов.
 */
final class StandeePackPage
{
    /**
     * Собирает страницу.
     *
     * @param array<int, StandeePackRecord> $items Наборы.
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
     * Наборы страницы.
     *
     * @return array<int, StandeePackRecord> Наборы.
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * Всего наборов.
     *
     * @return int Всего.
     */
    public function getTotal(): int
    {
        return $this->total;
    }
}
