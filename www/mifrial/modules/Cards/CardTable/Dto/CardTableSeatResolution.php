<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

/**
 * Результат выбора активного стула актора.
 */
final class CardTableSeatResolution
{
    /**
     * Создаёт результат резолвера.
     *
     * @param string $relation Роль актора.
     * @param CardTableSeatRecord|null $seat Активный стул.
     *
     * @return void
     */
    public function __construct(
        private readonly string $relation,
        private readonly ?CardTableSeatRecord $seat,
    ) {
    }

    /**
     * Роль актора.
     *
     * @return string host|seat|reserved|open.
     */
    public function getRelation(): string
    {
        return $this->relation;
    }

    /**
     * Активный стул.
     *
     * @return CardTableSeatRecord|null Стул.
     */
    public function getSeat(): ?CardTableSeatRecord
    {
        return $this->seat;
    }

    /**
     * Id активного стула.
     *
     * @return int|null Id.
     */
    public function getSeatId(): ?int
    {
        return $this->seat?->getId();
    }
}
