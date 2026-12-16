<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Dto;

use Mifrial\Cards\Card\Exception\CardInvalidException;

/**
 * Прочитанная строка состава колоды `card_deck_entry`.
 */
final class CardDeckEntryRecord
{
    /**
     * Создаёт запись состава.
     *
     * @param int $id Идентификатор.
     * @param int $deckId Колода.
     * @param int $definitionId Определение.
     * @param int $count Количество.
     * @param string|null $sectionCode Секция состава.
     *
     * @return void
     */
    private function __construct(
        private readonly int $id,
        private readonly int $deckId,
        private readonly int $definitionId,
        private readonly int $count,
        private readonly ?string $sectionCode,
    ) {
    }

    /**
     * Собирает запись из строки SmartTable.
     *
     * @param array<string, mixed> $fields Поля строки.
     *
     * @return self Запись.
     *
     * @throws CardInvalidException Если строка битая.
     */
    public static function fromNormalized(array $fields): self
    {
        $id = $fields['id'] ?? null;
        $deckId = $fields['deck_id'] ?? null;
        $definitionId = $fields['definition_id'] ?? null;
        $count = $fields['count'] ?? null;
        $sectionCode = $fields['section_code'] ?? null;
        if (
            !is_int($id) || !is_int($deckId) || !is_int($definitionId) || !is_int($count) || $count < 1
            || ($sectionCode !== null && !is_string($sectionCode))
        ) {
            throw new CardInvalidException('Card deck entry row is invalid');
        }

        return new self($id, $deckId, $definitionId, $count, $sectionCode === '' ? null : $sectionCode);
    }

    /**
     * Идентификатор.
     *
     * @return int Id.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Колода.
     *
     * @return int Id колоды.
     */
    public function getDeckId(): int
    {
        return $this->deckId;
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

    /**
     * Секция состава.
     *
     * @return string|null Код секции или null.
     */
    public function getSectionCode(): ?string
    {
        return $this->sectionCode;
    }
}
