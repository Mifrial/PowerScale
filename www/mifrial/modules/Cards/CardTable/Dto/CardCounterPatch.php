<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Присутствующие поля изменения строки счётчика.
 */
final class CardCounterPatch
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
     * Создаёт патч изменения числа.
     *
     * @param int $count Новое число.
     *
     * @return self DTO.
     *
     * @throws CardInvalidException Если число не целое.
     */
    public static function forCount(int $count): self
    {
        if ($count < 0) {
            throw new CardInvalidException('Card counter count is invalid');
        }

        return new self(['count' => $count]);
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
