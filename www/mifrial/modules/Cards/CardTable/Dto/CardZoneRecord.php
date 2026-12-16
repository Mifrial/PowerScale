<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Прочитанная строка зоны `card_zone`.
 */
final class CardZoneRecord
{
    /**
     * Создаёт запись зоны.
     *
     * @param int $id Id.
     * @param int $tableId Стол.
     * @param int|null $seatId Стул.
     * @param string $scopeKey Ключ области.
     * @param string $code Код зоны.
     * @param int $position Позиция.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $tableId,
        private readonly ?int $seatId,
        private readonly string $scopeKey,
        private readonly string $code,
        private readonly int $position,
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
        $seatId = $fields['seat_id'] ?? null;
        $scopeKey = $fields['scope_key'] ?? null;
        $code = $fields['code'] ?? null;
        $position = $fields['position'] ?? null;
        if (
            !is_int($id) || !is_int($tableId) || ($seatId !== null && !is_int($seatId))
            || !is_string($scopeKey) || !is_string($code) || !is_int($position)
        ) {
            throw new CardInvalidException('Card zone row is invalid');
        }

        return new self($id, $tableId, $seatId, $scopeKey, $code, $position);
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
     * Стул.
     *
     * @return int|null Id стула.
     */
    public function getSeatId(): ?int
    {
        return $this->seatId;
    }

    /**
     * Ключ области.
     *
     * @return string Ключ.
     */
    public function getScopeKey(): string
    {
        return $this->scopeKey;
    }

    /**
     * Код зоны.
     *
     * @return string Код.
     */
    public function getCode(): string
    {
        return $this->code;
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
}
