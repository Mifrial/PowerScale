<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Присутствующие поля изменения строки оверрайда.
 */
final class CardOverridePatch
{
    /**
     * Создаёт DTO из полей входа.
     *
     * @param array<string, mixed> $values Поля входа.
     *
     * @return void
     */
    private function __construct(
        private readonly array $values,
    ) {
    }

    /**
     * Создаёт патч значения и срока.
     *
     * @param mixed $value Новое значение.
     * @param string $until Новая подпись срока.
     *
     * @return self DTO.
     *
     * @throws CardInvalidException Если значение пустое.
     */
    public static function forValue(mixed $value, string $until): self
    {
        if ($value === null || is_object($value)) {
            throw new CardInvalidException('Card override value is invalid');
        }

        return new self(['value' => $value, 'until' => $until]);
    }

    /**
     * Поля строки.
     *
     * @return array<string, mixed> Поля.
     */
    public function fields(): array
    {
        return $this->values;
    }
}
