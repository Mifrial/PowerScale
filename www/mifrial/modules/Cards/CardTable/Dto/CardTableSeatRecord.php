<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Прочитанная строка стула `card_table_seat`.
 */
final class CardTableSeatRecord
{
    /**
     * Создаёт запись стула.
     *
     * @param int $id Id.
     * @param int $tableId Стол.
     * @param int|null $userId Занявший.
     * @param int|null $reservedUserId Резерв.
     * @param int $position Позиция.
     * @param int|null $deckId Дека.
     * @param int|null $turnOrder Порядок хода.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $tableId,
        private readonly ?int $userId,
        private readonly ?int $reservedUserId,
        private readonly int $position,
        private readonly ?int $deckId,
        private readonly ?int $turnOrder = null,
    ) {
    }

    /**
     * Собирает запись из строки.
     *
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return self Запись.
     *
     * @throws CardInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        $id = $fields['id'] ?? null;
        $tableId = $fields['table_id'] ?? null;
        $userId = $fields['user_id'] ?? null;
        $reservedUserId = $fields['reserved_user_id'] ?? null;
        $position = $fields['position'] ?? null;
        $deckId = $fields['deck_id'] ?? null;
        $turnOrder = $fields['turn_order'] ?? null;
        if (
            !is_int($id) || !is_int($tableId)
            || ($userId !== null && !is_int($userId))
            || ($reservedUserId !== null && !is_int($reservedUserId))
            || !is_int($position) || ($deckId !== null && !is_int($deckId))
            || ($turnOrder !== null && !is_int($turnOrder))
        ) {
            throw new CardInvalidException('Card table seat row is invalid');
        }

        return new self($id, $tableId, $userId, $reservedUserId, $position, $deckId, $turnOrder);
    }

    /**
     * Id.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Стол.
     *
     * @return int Id стола.
     */
    public function getTableId(): int
    {
        return $this->tableId;
    }

    /**
     * Занявший.
     *
     * @return int|null Id учётки.
     */
    public function getUserId(): ?int
    {
        return $this->userId;
    }

    /**
     * Резерв.
     *
     * @return int|null Id учётки.
     */
    public function getReservedUserId(): ?int
    {
        return $this->reservedUserId;
    }

    /**
     * Позиция.
     *
     * @return int Позиция.
     */
    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * Дека.
     *
     * @return int|null Id деки.
     */
    public function getDeckId(): ?int
    {
        return $this->deckId;
    }

    /**
     * Порядок хода.
     *
     * @return int|null Порядок.
     */
    public function getTurnOrder(): ?int
    {
        return $this->turnOrder;
    }
}
