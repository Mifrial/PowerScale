<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Прочитанная строка показа карты `card_table_offer`.
 */
final class CardTableOfferRecord
{
    /**
     * Создаёт запись показа.
     *
     * @param int $id Id.
     * @param int $tableId Стол.
     * @param int $instanceId Экземпляр карты.
     * @param int $fromSeatId Стул владельца показа.
     * @param int|null $targetSeatId Целевой стул (null — всем).
     * @param bool $faceUp Показана лицом вверх.
     * @param int|null $claimSeatId Стул заявителя.
     * @param string|null $claimKind Вид заявки take|play.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $tableId,
        private readonly int $instanceId,
        private readonly int $fromSeatId,
        private readonly ?int $targetSeatId,
        private readonly bool $faceUp,
        private readonly ?int $claimSeatId,
        private readonly ?string $claimKind,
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
        $instanceId = $fields['instance_id'] ?? null;
        $fromSeatId = $fields['from_seat_id'] ?? null;
        $targetSeatId = $fields['target_seat_id'] ?? null;
        $faceUp = $fields['face_up'] ?? null;
        $claimSeatId = $fields['claim_seat_id'] ?? null;
        $claimKind = $fields['claim_kind'] ?? null;
        if (
            !is_int($id) || !is_int($tableId) || !is_int($instanceId) || !is_int($fromSeatId)
            || ($targetSeatId !== null && !is_int($targetSeatId))
            || !is_bool($faceUp)
            || ($claimSeatId !== null && !is_int($claimSeatId))
            || ($claimKind !== null && !is_string($claimKind))
        ) {
            throw new CardInvalidException('Card table offer row is invalid');
        }

        return new self($id, $tableId, $instanceId, $fromSeatId, $targetSeatId, $faceUp, $claimSeatId, $claimKind);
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
     * Экземпляр карты.
     *
     * @return int Id экземпляра.
     */
    public function getInstanceId(): int
    {
        return $this->instanceId;
    }

    /**
     * Стул владельца показа.
     *
     * @return int Id стула.
     */
    public function getFromSeatId(): int
    {
        return $this->fromSeatId;
    }

    /**
     * Целевой стул.
     *
     * @return int|null Id стула или null для всех.
     */
    public function getTargetSeatId(): ?int
    {
        return $this->targetSeatId;
    }

    /**
     * Показана лицом вверх.
     *
     * @return bool Признак.
     */
    public function isFaceUp(): bool
    {
        return $this->faceUp;
    }

    /**
     * Стул заявителя.
     *
     * @return int|null Id стула.
     */
    public function getClaimSeatId(): ?int
    {
        return $this->claimSeatId;
    }

    /**
     * Вид заявки.
     *
     * @return string|null take|play.
     */
    public function getClaimKind(): ?string
    {
        return $this->claimKind;
    }

    /**
     * Есть ли ожидающая заявка.
     *
     * @return bool Признак.
     */
    public function hasClaim(): bool
    {
        return $this->claimSeatId !== null && $this->claimKind !== null;
    }
}
