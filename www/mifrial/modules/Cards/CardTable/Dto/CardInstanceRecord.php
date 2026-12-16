<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Прочитанная строка экземпляра карты `card_instance`.
 */
final class CardInstanceRecord
{
    /**
     * Создаёт запись экземпляра.
     *
     * @param int $id Id.
     * @param int $zoneId Зона.
     * @param int|null $definitionId Определение.
     * @param int|null $sourceInstanceId Исходный экземпляр.
     * @param int|null $ownerSeatId Владелец.
     * @param int|null $controllerSeatId Контроллер.
     * @param bool $faceUp Лицом вверх.
     * @param bool $rotated Повёрнута.
     * @param bool $isToken Фишка.
     * @param int $position Позиция.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $zoneId,
        private readonly ?int $definitionId,
        private readonly ?int $sourceInstanceId,
        private readonly ?int $ownerSeatId,
        private readonly ?int $controllerSeatId,
        private readonly bool $faceUp,
        private readonly bool $rotated,
        private readonly bool $isToken,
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
        $zoneId = $fields['zone_id'] ?? null;
        $definitionId = $fields['definition_id'] ?? null;
        $sourceInstanceId = $fields['source_instance_id'] ?? null;
        $ownerSeatId = $fields['owner_seat_id'] ?? null;
        $controllerSeatId = $fields['controller_seat_id'] ?? null;
        $faceUp = $fields['face_up'] ?? null;
        $rotated = $fields['rotated'] ?? null;
        $isToken = $fields['is_token'] ?? null;
        $position = $fields['position'] ?? null;
        if (
            !is_int($id) || !is_int($zoneId)
            || ($definitionId !== null && !is_int($definitionId))
            || ($sourceInstanceId !== null && !is_int($sourceInstanceId))
            || ($ownerSeatId !== null && !is_int($ownerSeatId))
            || ($controllerSeatId !== null && !is_int($controllerSeatId))
            || !is_bool($faceUp) || !is_bool($rotated) || !is_bool($isToken) || !is_int($position)
        ) {
            throw new CardInvalidException('Card instance row is invalid');
        }

        return new self(
            $id,
            $zoneId,
            $definitionId,
            $sourceInstanceId,
            $ownerSeatId,
            $controllerSeatId,
            $faceUp,
            $rotated,
            $isToken,
            $position,
        );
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
     * Зона.
     *
     * @return int Id зоны.
     */
    public function getZoneId(): int
    {
        return $this->zoneId;
    }

    /**
     * Определение.
     *
     * @return int|null Id определения.
     */
    public function getDefinitionId(): ?int
    {
        return $this->definitionId;
    }

    /**
     * Исходный экземпляр.
     *
     * @return int|null Id экземпляра.
     */
    public function getSourceInstanceId(): ?int
    {
        return $this->sourceInstanceId;
    }

    /**
     * Владелец.
     *
     * @return int|null Id стула.
     */
    public function getOwnerSeatId(): ?int
    {
        return $this->ownerSeatId;
    }

    /**
     * Контроллер.
     *
     * @return int|null Id стула.
     */
    public function getControllerSeatId(): ?int
    {
        return $this->controllerSeatId;
    }

    /**
     * Лицом вверх.
     *
     * @return bool Признак.
     */
    public function isFaceUp(): bool
    {
        return $this->faceUp;
    }

    /**
     * Повёрнута.
     *
     * @return bool Признак.
     */
    public function isRotated(): bool
    {
        return $this->rotated;
    }

    /**
     * Фишка.
     *
     * @return bool Признак.
     */
    public function isToken(): bool
    {
        return $this->isToken;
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
