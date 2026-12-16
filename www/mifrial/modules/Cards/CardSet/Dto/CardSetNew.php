<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Присутствующие поля нового набора карт.
 */
final class CardSetNew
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
     * Разбирает поля создания набора.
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
        $name = $fields['name'] ?? null;
        if (!is_string($ruleset) || !is_string($name)) {
            throw new CardInvalidException('Card set input is invalid');
        }

        return new self(['ruleset' => $ruleset, 'name' => $name]);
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
        $ruleset = $this->values['ruleset'] ?? '';

        return is_string($ruleset) ? $ruleset : '';
    }

    /**
     * Название набора.
     *
     * @return string Название.
     */
    public function getName(): string
    {
        $name = $this->values['name'] ?? '';

        return is_string($name) ? $name : '';
    }
}
