<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;
use Mifrial\Cards\CardSet\Dto\CardSetNew;
use Mifrial\Cards\CardSet\Dto\CardSetQuery;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Exception\CardSetDeniedException;
use Mifrial\Cards\CardSet\Interface\Service\ICardSets;
use Mifrial\Cards\CardSet\Repository\CardSetRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Фасад наборов карт с проверкой владения и активности системы.
 */
final class CardSets implements ICardSets
{
    /**
     * Создаёт фасад.
     *
     * @param CardSetRepository $cardSetRepository Строки наборов.
     * @param IRuleSetManifests $ruleSetManifests Системы правил.
     *
     * @return void
     */
    public function __construct(
        private readonly CardSetRepository $cardSetRepository,
        private readonly IRuleSetManifests $ruleSetManifests,
    ) {
    }

    /**
     * Набор по id.
     *
     * @param int $id Идентификатор.
     * @param bool $includeInactive Включая выключенные.
     *
     * @return CardSetRecord Запись.
     */
    public function getSet(int $id, bool $includeInactive = false): CardSetRecord
    {
        $record = $this->cardSetRepository->getById($id);
        if (!$includeInactive && !$record->isActive()) {
            throw new CardNotFoundException('Card set was not found');
        }

        return $record;
    }

    /**
     * Возвращает наборы по списку id.
     *
     * @param array<int, int> $ids Идентификаторы.
     * @param bool $includeInactive Включать выключенные наборы.
     *
     * @return array<int, CardSetRecord> Записи по id.
     */
    public function findByIds(array $ids, bool $includeInactive = true): array
    {
        $records = $this->cardSetRepository->findByIds($ids);
        if ($includeInactive) {
            return $records;
        }

        return array_filter($records, static fn (CardSetRecord $set): bool => $set->isActive());
    }

    /**
     * Страница активных наборов.
     *
     * @param CardSetQuery $query Фильтр.
     *
     * @return array<int, CardSetRecord> Записи.
     */
    public function findSetPage(CardSetQuery $query): array
    {
        return $this->cardSetRepository->findPage($query);
    }

    /**
     * Количество активных наборов.
     *
     * @param CardSetQuery $query Фильтр.
     *
     * @return int Всего.
     */
    public function countSetPage(CardSetQuery $query): int
    {
        return $this->cardSetRepository->count($query);
    }

    /**
     * Создаёт набор от имени актора.
     *
     * @param RequestActor $actor Актор.
     * @param CardSetNew $new Поля.
     *
     * @return CardSetRecord Созданный набор.
     */
    public function createSet(RequestActor $actor, CardSetNew $new): CardSetRecord
    {
        $ruleset = trim($new->getRuleset());
        $manifest = $this->ruleSetManifests->getByCode($ruleset);
        if (!$manifest->isActive()) {
            throw new CardInvalidException('Card ruleset is inactive');
        }

        $name = $this->normalizeName($new->getName());
        $setId = $this->cardSetRepository->add($actor->getUserId(), $ruleset, $name);

        return $this->cardSetRepository->getById($setId);
    }

    /**
     * Переименовывает набор владельцем.
     *
     * @param RequestActor $actor Актор.
     * @param int $setId Набор.
     * @param string $name Новое имя.
     *
     * @return CardSetRecord Обновлённый набор.
     */
    public function updateSet(RequestActor $actor, int $setId, string $name): CardSetRecord
    {
        $current = $this->cardSetRepository->getById($setId);
        $this->assertOwner($current, $actor);
        if (!$current->isActive()) {
            throw new CardInvalidException('Card set is inactive');
        }

        $this->cardSetRepository->update($setId, $this->normalizeName($name));

        return $this->cardSetRepository->getById($setId);
    }

    /**
     * Мягко выключает набор владельцем.
     *
     * @param RequestActor $actor Актор.
     * @param int $setId Набор.
     *
     * @return void
     */
    public function deactivateSet(RequestActor $actor, int $setId): void
    {
        $current = $this->cardSetRepository->getById($setId);
        $this->assertOwner($current, $actor);
        if (!$current->isActive()) {
            return;
        }

        $this->cardSetRepository->setActive($setId, false);
    }

    /**
     * Требует владельца набора.
     *
     * @param CardSetRecord $set Набор.
     * @param RequestActor $actor Актор.
     *
     * @return void
     *
     * @throws CardSetDeniedException Если актор не владелец.
     */
    private function assertOwner(CardSetRecord $set, RequestActor $actor): void
    {
        if ($set->getOwnerId() !== $actor->getUserId()) {
            throw new CardSetDeniedException();
        }
    }

    /**
     * Проверяет название набора.
     *
     * @param string $raw Название.
     *
     * @return string Название после trim.
     *
     * @throws CardInvalidException Если пусто или длиннее лимита.
     */
    private function normalizeName(string $raw): string
    {
        $name = trim($raw);
        if ($name === '' || mb_strlen($name, 'UTF-8') > CardDefinitionLimits::NAME_MAX) {
            throw new CardInvalidException('Card set name is invalid', null, ['field' => 'name']);
        }

        return $name;
    }
}
