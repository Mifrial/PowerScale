<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

/**
 * Страница сводок карточных столов.
 */
final class CardTablePage
{
    /**
     * Создаёт страницу.
     *
     * @param array<int, CardTableSummary> $items Сводки.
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
     * Сводки.
     *
     * @return array<int, CardTableSummary> Список.
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * Всего.
     *
     * @return int Число.
     */
    public function getTotal(): int
    {
        return $this->total;
    }
}
