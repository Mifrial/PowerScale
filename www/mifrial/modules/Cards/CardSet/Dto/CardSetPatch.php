<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Присутствующие поля правки набора карт.
 */
final class CardSetPatch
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
     * Разбирает поля правки набора.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return self Patch.
     *
     * @throws CardInvalidException Если name отсутствует или не строка.
     */
    public static function fromNormalized(array $fields): self
    {
        $name = $fields['name'] ?? null;
        if (!is_string($name)) {
            throw new CardInvalidException('Card set patch is invalid');
        }

        return new self(['name' => $name]);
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
     * Новое название.
     *
     * @return string Название.
     */
    public function getName(): string
    {
        $name = $this->values['name'] ?? '';

        return is_string($name) ? $name : '';
    }
}
