<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Поля создания карточного стола.
 */
final class CardTableNew
{
    /**
     * Создаёт DTO создания.
     *
     * @param string $ruleset Система правил.
     * @param string $mode Режим.
     * @param string $name Название.
     * @param mixed $seats Сырой список стульев.
     * @param bool $hotSeat Хот-сит режим.
     *
     * @return void
     */
    private function __construct(
        private readonly string $ruleset,
        private readonly string $mode,
        private readonly string $name,
        private readonly mixed $seats,
        private readonly bool $hotSeat,
    ) {
    }

    /**
     * Разбирает обязательные поля создания.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return self DTO.
     *
     * @throws CardInvalidException Если обязательные поля отсутствуют.
     */
    public static function fromNormalized(array $fields): self
    {
        $ruleset = $fields['ruleset'] ?? null;
        $mode = $fields['mode'] ?? null;
        $name = $fields['name'] ?? null;
        $hotSeat = $fields['hotSeat'] ?? false;
        if (
            !is_string($ruleset) || !is_string($mode) || !is_string($name)
            || !is_bool($hotSeat)
        ) {
            throw new CardInvalidException('Card table input is invalid');
        }

        return new self($ruleset, $mode, $name, $fields['seats'] ?? null, $hotSeat);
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
     * Сырой список стульев.
     *
     * @return mixed Список.
     */
    public function getSeats(): mixed
    {
        return $this->seats;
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
}
