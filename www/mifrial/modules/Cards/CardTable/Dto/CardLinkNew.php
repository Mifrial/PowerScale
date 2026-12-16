<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardTable\Enum\CardLinkKind;

/**
 * Присутствующие поля новой строки связи карт.
 */
final class CardLinkNew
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
     * Разбирает поля новой связи.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return self DTO.
     *
     * @throws CardInvalidException Если поля битые.
     */
    public static function fromNormalized(array $fields): self
    {
        $kind = $fields['kind'] ?? null;
        if (
            !is_int($fields['tableId'] ?? null)
            || !is_int($fields['parentInstanceId'] ?? null)
            || !is_int($fields['childInstanceId'] ?? null)
            || !$kind instanceof CardLinkKind
            || !is_int($fields['position'] ?? null)
        ) {
            throw new CardInvalidException('Card link input is invalid');
        }

        return new self([
            'table_id' => $fields['tableId'],
            'parent_instance_id' => $fields['parentInstanceId'],
            'child_instance_id' => $fields['childInstanceId'],
            'kind' => $kind->value,
            'position' => $fields['position'],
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
