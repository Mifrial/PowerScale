<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Присутствующие поля новой колоды.
 */
final class CardDeckNew
{
    /**
     * Создаёт DTO из полей входа.
     *
     * @param array<string, mixed> $values Нормализованные поля.
     *
     * @return void
     */
    private function __construct(
        private readonly array $values,
    ) {
    }

    /**
     * Разбирает поля создания колоды.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return self Набор.
     *
     * @throws CardInvalidException Если обязательное поле отсутствует или неверно.
     */
    public static function fromNormalized(array $fields): self
    {
        $ruleset = $fields['ruleset'] ?? null;
        $mode = $fields['mode'] ?? null;
        $name = $fields['name'] ?? null;
        if (!is_string($ruleset) || !is_string($mode) || !is_string($name)) {
            throw new CardInvalidException('Card deck input is invalid');
        }

        return new self(['ruleset' => $ruleset, 'mode' => $mode, 'name' => $name]);
    }

    /**
     * Возвращает присутствующие поля.
     *
     * @return array<string, mixed> Поля.
     */
    public function fields(): array
    {
        return $this->values;
    }

    /**
     * Код системы правил.
     *
     * @return string Код.
     */
    public function getRuleset(): string
    {
        return is_string($this->values['ruleset'] ?? null) ? $this->values['ruleset'] : '';
    }

    /**
     * Код режима.
     *
     * @return string Код.
     */
    public function getMode(): string
    {
        return is_string($this->values['mode'] ?? null) ? $this->values['mode'] : '';
    }

    /**
     * Название колоды.
     *
     * @return string Название.
     */
    public function getName(): string
    {
        return is_string($this->values['name'] ?? null) ? $this->values['name'] : '';
    }
}
