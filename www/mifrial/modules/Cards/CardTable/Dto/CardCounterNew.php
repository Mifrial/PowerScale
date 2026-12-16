<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Enum\CounterTargetType;

/**
 * Присутствующие поля новой строки счётчика.
 */
final class CardCounterNew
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
     * Разбирает поля новой строки.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return self DTO.
     *
     * @throws CardInvalidException Если поля битые.
     */
    public static function fromNormalized(array $fields): self
    {
        $targetType = $fields['targetType'] ?? null;
        if (
            !is_int($fields['tableId'] ?? null)
            || !$targetType instanceof CounterTargetType
            || !is_int($fields['targetId'] ?? null)
            || !is_string($fields['type'] ?? null)
            || !is_int($fields['count'] ?? null)
        ) {
            throw new CardInvalidException('Card counter input is invalid');
        }

        return new self([
            'table_id' => $fields['tableId'],
            'target_type' => $targetType->value,
            'target_id' => $fields['targetId'],
            'type' => $fields['type'],
            'count' => $fields['count'],
        ]);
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
