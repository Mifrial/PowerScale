<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Core\Kernel\Value\DateTime;

/**
 * Прочитанная строка колоды `card_deck`.
 */
final class CardDeckRecord
{
    /**
     * Создаёт запись колоды.
     *
     * @param int $id Идентификатор.
     * @param int $ownerId Владелец.
     * @param string $ruleset Система правил.
     * @param string $mode Режим.
     * @param string $name Название.
     * @param bool $active Активность.
     * @param DateTime $createdAt Создана.
     * @param DateTime $updatedAt Изменена.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $ownerId,
        private readonly string $ruleset,
        private readonly string $mode,
        private readonly string $name,
        private readonly bool $active,
        private readonly DateTime $createdAt,
        private readonly DateTime $updatedAt,
    ) {
    }

    /**
     * Собирает запись из строки SmartTable.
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
        $ownerId = $fields['owner_id'] ?? null;
        $ruleset = $fields['ruleset'] ?? null;
        $mode = $fields['mode'] ?? null;
        $name = $fields['name'] ?? null;
        $active = $fields['active'] ?? null;
        $createdAt = $fields['created_at'] ?? null;
        $updatedAt = $fields['updated_at'] ?? null;
        if (
            !is_int($id)
            || !is_int($ownerId)
            || !is_string($ruleset)
            || !is_string($mode)
            || !is_string($name)
            || !is_bool($active)
            || !$createdAt instanceof DateTime
            || !$updatedAt instanceof DateTime
        ) {
            throw new CardInvalidException('Card deck row is invalid');
        }

        return new self($id, $ownerId, $ruleset, $mode, $name, $active, $createdAt, $updatedAt);
    }

    /**
     * Идентификатор.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Владелец.
     *
     * @return int Id учётки.
     */
    public function getOwnerId(): int
    {
        return $this->ownerId;
    }

    /**
     * Система правил.
     *
     * @return string Код.
     */
    public function getRuleset(): string
    {
        return $this->ruleset;
    }

    /**
     * Режим.
     *
     * @return string Код.
     */
    public function getMode(): string
    {
        return $this->mode;
    }

    /**
     * Название.
     *
     * @return string Название.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Активность.
     *
     * @return bool Признак.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Момент создания.
     *
     * @return DateTime Время.
     */
    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }

    /**
     * Момент изменения.
     *
     * @return DateTime Время.
     */
    public function getUpdatedAt(): DateTime
    {
        return $this->updatedAt;
    }
}
