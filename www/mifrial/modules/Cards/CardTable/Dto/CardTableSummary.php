<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

/**
 * Сводка карточного стола для списка.
 */
final class CardTableSummary
{
    /**
     * Создаёт сводку.
     *
     * @param int $id Id.
     * @param int $hostId Хост.
     * @param string $ruleset Система.
     * @param string $mode Режим.
     * @param string $name Название.
     * @param string $status Статус.
     * @param int $version Версия.
     * @param int $seatCount Всего стульев.
     * @param int $occupiedSeatCount Занято.
     * @param int $freeSeatCount Свободно.
     * @param int|null $mySeatId Стул актора.
     * @param string $relation Роль.
     * @param int $createdAt Создан.
     * @param int $updatedAt Изменён.
     * @param bool $hotSeat Хот-сит режим.
     *
     * @return void
     */
    public function __construct(
        private readonly int $id,
        private readonly int $hostId,
        private readonly string $ruleset,
        private readonly string $mode,
        private readonly string $name,
        private readonly string $status,
        private readonly int $version,
        private readonly int $seatCount,
        private readonly int $occupiedSeatCount,
        private readonly int $freeSeatCount,
        private readonly ?int $mySeatId,
        private readonly string $relation,
        private readonly int $createdAt,
        private readonly int $updatedAt,
        private readonly bool $hotSeat = false,
    ) {
    }

    /**
     * JSON-вид сводки.
     *
     * @return array<string, mixed> Поля.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'hostId' => $this->hostId,
            'ruleset' => $this->ruleset,
            'mode' => $this->mode,
            'hotSeat' => $this->hotSeat,
            'name' => $this->name,
            'status' => $this->status,
            'version' => $this->version,
            'seatCount' => $this->seatCount,
            'occupiedSeatCount' => $this->occupiedSeatCount,
            'freeSeatCount' => $this->freeSeatCount,
            'mySeatId' => $this->mySeatId,
            'relation' => $this->relation,
            'createdAt' => $this->createdAt,
            'updatedAt' => $this->updatedAt,
        ];
    }

    /**
     * Хот-сит режим.
     *
     * @return bool Признак.
     */
    public function isHotSeat(): bool
    {
        return $this->hotSeat;
    }

    /**
     * Роль актора.
     *
     * @return string Роль.
     */
    public function getRelation(): string
    {
        return $this->relation;
    }

    /**
     * Момент изменения.
     *
     * @return int Unix.
     */
    public function getUpdatedAt(): int
    {
        return $this->updatedAt;
    }

    /**
     * Id стола.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }
}
