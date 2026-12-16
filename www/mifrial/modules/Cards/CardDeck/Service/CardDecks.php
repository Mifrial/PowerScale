<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryNew;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryRecord;
use Mifrial\Cards\CardDeck\Dto\CardDeckNew;
use Mifrial\Cards\CardDeck\Dto\CardDeckQuery;
use Mifrial\Cards\CardDeck\Dto\CardDeckRecord;
use Mifrial\Cards\CardDeck\Exception\CardDeckDeniedException;
use Mifrial\Cards\CardDeck\Interface\Service\ICardDecks;
use Mifrial\Cards\CardDeck\Repository\CardDeckEntryRepository;
use Mifrial\Cards\CardDeck\Repository\CardDeckRepository;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;

/**
 * Фасад колод: владение, мягкое удаление, публичное чтение и состав.
 */
final class CardDecks implements ICardDecks
{
    /**
     * Создаёт фасад.
     *
     * @param CardDeckRepository $deckRepository Колоды.
     * @param CardDeckEntryRepository $entryRepository Состав.
     * @param CardDeckRules $deckRules Правила.
     * @param ICardDefinitions $cardDefinitions Определения.
     * @param ICardSets $cardSets Наборы.
     * @param ITransactionRunner $transactionRunner Транзакции.
     *
     * @return void
     */
    public function __construct(
        private readonly CardDeckRepository $deckRepository,
        private readonly CardDeckEntryRepository $entryRepository,
        private readonly CardDeckRules $deckRules,
        private readonly ICardDefinitions $cardDefinitions,
        private readonly ICardSets $cardSets,
        private readonly ITransactionRunner $transactionRunner,
    ) {
    }

    /**
     * Колода по id.
     *
     * @param int $id Идентификатор.
     * @param bool $includeInactive Включая выключенные.
     *
     * @return CardDeckRecord Запись.
     */
    public function getDeck(int $id, bool $includeInactive = false): CardDeckRecord
    {
        $record = $this->deckRepository->getById($id);
        if (!$includeInactive && !$record->isActive()) {
            throw new CardNotFoundException('Card deck was not found');
        }

        return $record;
    }

    /**
     * Страница активных колод.
     *
     * @param CardDeckQuery $query Фильтр.
     *
     * @return array<int, CardDeckRecord> Записи.
     */
    public function findDeckPage(CardDeckQuery $query): array
    {
        return $this->deckRepository->findPage($query);
    }

    /**
     * Количество активных колод.
     *
     * @param CardDeckQuery $query Фильтр.
     *
     * @return int Всего.
     */
    public function countDeckPage(CardDeckQuery $query): int
    {
        return $this->deckRepository->count($query);
    }

    /**
     * Весь состав колоды по id ASC.
     *
     * @param int $deckId Колода.
     *
     * @return array<int, CardDeckEntryRecord> Записи.
     */
    public function findDeckEntries(int $deckId): array
    {
        return $this->entryRepository->findByDeckId($deckId);
    }

    /**
     * Создаёт колоду от имени актора.
     *
     * @param RequestActor $actor Актор.
     * @param CardDeckNew $new Поля.
     *
     * @return CardDeckRecord Созданная колода.
     */
    public function createDeck(RequestActor $actor, CardDeckNew $new): CardDeckRecord
    {
        $type = $this->deckRules->resolveCreateType($new->getRuleset(), $new->getMode());
        $name = $this->deckRules->normalizeName($new->getName());
        $deckId = $this->deckRepository->add($actor->getUserId(), $type['ruleset'], $type['mode'], $name);

        return $this->deckRepository->getById($deckId);
    }

    /**
     * Переименовывает колоду владельцем.
     *
     * @param RequestActor $actor Актор.
     * @param int $deckId Колода.
     * @param string $name Новое имя.
     *
     * @return CardDeckRecord Обновлённая колода.
     */
    public function updateDeck(RequestActor $actor, int $deckId, string $name): CardDeckRecord
    {
        $current = $this->deckRepository->getById($deckId);
        $this->assertOwner($current, $actor);
        if (!$current->isActive()) {
            throw new CardInvalidException('Card deck is inactive');
        }

        $this->deckRepository->updateName($deckId, $this->deckRules->normalizeName($name));

        return $this->deckRepository->getById($deckId);
    }

    /**
     * Мягко выключает колоду владельцем.
     *
     * @param RequestActor $actor Актор.
     * @param int $deckId Колода.
     *
     * @return void
     */
    public function deactivateDeck(RequestActor $actor, int $deckId): void
    {
        $current = $this->deckRepository->getById($deckId);
        $this->assertOwner($current, $actor);
        if (!$current->isActive()) {
            return;
        }

        $this->deckRepository->setActive($deckId, false);
    }

    /**
     * Полностью заменяет состав колоды владельцем.
     *
     * @param RequestActor $actor Актор.
     * @param int $deckId Колода.
     * @param array<int, CardDeckEntryNew> $entries Новый состав.
     *
     * @return void
     */
    public function replaceDeckEntries(RequestActor $actor, int $deckId, array $entries): void
    {
        $deck = $this->deckRepository->getById($deckId);
        $this->assertOwner($deck, $actor);
        if (!$deck->isActive()) {
            throw new CardInvalidException('Card deck is inactive');
        }

        $stored = $this->entryRepository->findByDeckId($deckId);
        $this->applyReplacement($deck, $entries, $stored);
    }

    /**
     * Проверяет и атомарно применяет замену состава.
     *
     * @param CardDeckRecord $deck Колода.
     * @param array<int, CardDeckEntryNew> $entries Новый состав.
     * @param array<int, CardDeckEntryRecord> $stored Сохранённый состав.
     *
     * @return void
     */
    private function applyReplacement(CardDeckRecord $deck, array $entries, array $stored): void
    {
        $disabledField = $this->deckRules->getDisabledTypeField($deck);
        if ($disabledField !== null) {
            $this->deckRules->assertEntriesUnchanged($entries, $stored, $disabledField);

            return;
        }

        $definitions = $this->loadDefinitions($entries);
        $sets = $this->loadSets($definitions);
        $this->deckRules->validateEntries($deck, $entries, $stored, $definitions, $sets);
        $this->transactionRunner->run(function () use ($deck, $entries, $stored): void {
            $this->writeEntries($deck->getId(), $entries, $stored);
        });
    }

    /**
     * Загружает определения записей одним батчем.
     *
     * @param array<int, CardDeckEntryNew> $entries Записи.
     *
     * @return array<int, CardDefinitionRecord> Определения по id.
     */
    private function loadDefinitions(array $entries): array
    {
        $ids = [];
        foreach ($entries as $entry) {
            $ids[$entry->getDefinitionId()] = $entry->getDefinitionId();
        }

        return $ids === [] ? [] : $this->cardDefinitions->findByIds(array_values($ids), true);
    }

    /**
     * Загружает наборы найденных определений одним батчем.
     *
     * @param array<int, CardDefinitionRecord> $definitions Определения.
     *
     * @return array<int, CardSetRecord> Наборы по id.
     */
    private function loadSets(array $definitions): array
    {
        $ids = [];
        foreach ($definitions as $definition) {
            $ids[$definition->getSetId()] = $definition->getSetId();
        }

        return $ids === [] ? [] : $this->cardSets->findByIds(array_values($ids), true);
    }

    /**
     * Пишет разницу состава внутри транзакции.
     *
     * @param int $deckId Колода.
     * @param array<int, CardDeckEntryNew> $entries Новый состав.
     * @param array<int, CardDeckEntryRecord> $stored Сохранённый состав.
     *
     * @return void
     */
    private function writeEntries(int $deckId, array $entries, array $stored): void
    {
        $incoming = [];
        foreach ($entries as $entry) {
            $incoming[$entry->getDefinitionId()] = $entry;
        }

        $existing = [];
        foreach ($stored as $record) {
            $existing[$record->getDefinitionId()] = $record;
            $this->syncStoredEntry($record, $incoming);
        }

        foreach ($incoming as $definitionId => $entry) {
            if (!isset($existing[$definitionId])) {
                $this->entryRepository->add(
                    $deckId,
                    $definitionId,
                    $entry->getCount(),
                    $entry->getSectionCode(),
                );
            }
        }
    }

    /**
     * Обновляет или удаляет одну сохранённую запись.
     *
     * @param CardDeckEntryRecord $record Сохранённая запись.
     * @param array<int, CardDeckEntryNew> $incoming Новые записи по definitionId.
     *
     * @return void
     */
    private function syncStoredEntry(CardDeckEntryRecord $record, array $incoming): void
    {
        $definitionId = $record->getDefinitionId();
        if (!array_key_exists($definitionId, $incoming)) {
            $this->entryRepository->deleteById($record->getId());

            return;
        }

        $entry = $incoming[$definitionId];
        if (
            $entry->getCount() !== $record->getCount()
            || $entry->getSectionCode() !== $record->getSectionCode()
        ) {
            $this->entryRepository->updateEntry($record->getId(), $entry->getCount(), $entry->getSectionCode());
        }
    }

    /**
     * Требует владельца колоды.
     *
     * @param CardDeckRecord $deck Колода.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws CardDeckDeniedException Если актор не владелец.
     */
    private function assertOwner(CardDeckRecord $deck, RequestActor $actor): void
    {
        if ($deck->getOwnerId() !== $actor->getUserId()) {
            throw new CardDeckDeniedException();
        }
    }
}
