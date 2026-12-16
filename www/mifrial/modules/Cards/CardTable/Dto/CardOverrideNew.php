<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Присутствующие поля новой строки оверрайда.
 */
final class CardOverrideNew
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
        $value = $fields['value'] ?? null;
        if (
            !is_int($fields['instanceId'] ?? null)
            || !is_string($fields['field'] ?? null)
            || $value === null
            || is_object($value)
            || !is_string($fields['until'] ?? null)
        ) {
            throw new CardInvalidException('Card override input is invalid');
        }

        return new self([
            'instance_id' => $fields['instanceId'],
            'field' => $fields['field'],
            'value' => $value,
            'until' => $fields['until'],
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
