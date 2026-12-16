<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Новая запись состава колоды.
 */
final class CardDeckEntryNew
{
    /**
     * Создаёт запись состава.
     *
     * @param int $definitionId Определение.
     * @param int $count Количество.
     *
     * @return void
     */
    private function __construct(
        private readonly int $definitionId,
        private readonly int $count,
    ) {
    }

    /**
     * Разбирает поля записи состава.
     *
     * @param array<string, mixed> $fields Поля входа.
     *
     * @return self Запись.
     *
     * @throws CardInvalidException Если поля неверны.
     */
    public static function fromNormalized(array $fields): self
    {
        $definitionId = $fields['definitionId'] ?? null;
        $count = $fields['count'] ?? null;
        if (!is_int($definitionId) || !is_int($count)) {
            throw new CardInvalidException('Card deck entry input is invalid');
        }

        return new self($definitionId, $count);
    }

    /**
     * Определение карты.
     *
     * @return int Id определения.
     */
    public function getDefinitionId(): int
    {
        return $this->definitionId;
    }

    /**
     * Количество копий.
     *
     * @return int Количество.
     */
    public function getCount(): int
    {
        return $this->count;
    }
}
