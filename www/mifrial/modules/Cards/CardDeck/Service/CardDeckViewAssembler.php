<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryRecord;
use Mifrial\Cards\CardDeck\Dto\CardDeckRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitionViews;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;

/**
 * Собирает JSON-виды колоды и её состава с проекциями определений.
 */
final class CardDeckViewAssembler
{
    /**
     * Создаёт сборщик.
     *
     * @param ICardDefinitionViews $definitionViews Батчевые виды определений.
     * @param ICardSets $cardSets Наборы для подписи состава.
     *
     * @return void
     */
    public function __construct(
        private readonly ICardDefinitionViews $definitionViews,
        private readonly ICardSets $cardSets,
    ) {
    }

    /**
     * Собирает JSON колоды точного контракта шага 1.
     *
     * @param CardDeckRecord $record Запись.
     *
     * @return array<string, mixed> JSON.
     */
    public function assemble(CardDeckRecord $record): array
    {
        return [
            'id' => $record->getId(),
            'ownerId' => $record->getOwnerId(),
            'ruleset' => $record->getRuleset(),
            'mode' => $record->getMode(),
            'name' => $record->getName(),
            'active' => $record->isActive(),
            'createdAt' => $record->getCreatedAt()->toUnix(),
            'updatedAt' => $record->getUpdatedAt()->toUnix(),
        ];
    }

    /**
     * Собирает подробный JSON колоды с составом.
     *
     * @param CardDeckRecord $deck Колода.
     * @param array<int, CardDeckEntryRecord> $entries Состав.
     *
     * @return array{deck: array<string, mixed>, entries: array<int, array<string, mixed>>} JSON.
     */
    public function assembleDetail(CardDeckRecord $deck, array $entries): array
    {
        $definitionIds = [];
        foreach ($entries as $entry) {
            $definitionIds[] = $entry->getDefinitionId();
        }

        $views = $definitionIds === [] ? [] : $this->definitionViews->findViews($definitionIds, true);
        $sets = $this->loadSets($views);
        $entryViews = [];
        foreach ($entries as $entry) {
            $entryViews[] = $this->assembleEntry($entry, $views, $sets);
        }

        return ['deck' => $this->assemble($deck), 'entries' => $entryViews];
    }

    /**
     * Загружает наборы по уникальным setId проекций.
     *
     * @param array<int, array<string, mixed>> $views Проекции определений.
     *
     * @return array<int, CardSetRecord> Наборы по id.
     */
    private function loadSets(array $views): array
    {
        $setIds = [];
        foreach ($views as $view) {
            $setId = $view['setId'] ?? null;
            if (is_int($setId)) {
                $setIds[$setId] = $setId;
            }
        }

        return $setIds === [] ? [] : $this->cardSets->findByIds(array_values($setIds), true);
    }

    /**
     * Собирает JSON одной записи состава.
     *
     * @param CardDeckEntryRecord $entry Запись состава.
     * @param array<int, array<string, mixed>> $views Проекции определений.
     * @param array<int, CardSetRecord> $sets Наборы по id.
     *
     * @return array<string, mixed> JSON.
     *
     * @throws CardInvalidException Если проекция определения отсутствует.
     */
    private function assembleEntry(CardDeckEntryRecord $entry, array $views, array $sets): array
    {
        $definitionId = $entry->getDefinitionId();
        $view = $views[$definitionId] ?? null;
        if (!is_array($view)) {
            throw new CardInvalidException('Card definition view is missing');
        }

        $setId = $view['setId'] ?? null;
        $set = is_int($setId) ? ($sets[$setId] ?? null) : null;

        return [
            'deckId' => $entry->getDeckId(),
            'definitionId' => $definitionId,
            'count' => $entry->getCount(),
            'sectionCode' => $entry->getSectionCode(),
            'definition' => $view,
            'setName' => $set instanceof CardSetRecord ? $set->getName() : '',
            'setActive' => $set instanceof CardSetRecord && $set->isActive(),
        ];
    }
}
