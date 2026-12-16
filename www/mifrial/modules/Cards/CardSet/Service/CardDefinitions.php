<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardSet\Dto\CardDefinitionNew;
use Mifrial\Cards\CardSet\Dto\CardDefinitionPatch;
use Mifrial\Cards\CardSet\Dto\CardDefinitionQuery;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Exception\CardSetDeniedException;
use Mifrial\Cards\CardSet\Interface\Service\ICardDefinitions;
use Mifrial\Cards\CardSet\Repository\CardDefinitionRepository;
use Mifrial\Cards\CardSet\Repository\CardSetRepository;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Фасад определений карт: владение набором, активность и публичные фильтры.
 */
final class CardDefinitions implements ICardDefinitions
{
    private const CURSOR_PAGE = 500;

    /**
     * Создаёт фасад.
     *
     * @param CardSetRepository $cardSetRepository Наборы.
     * @param CardDefinitionRepository $definitionRepository Определения.
     * @param CardDefinitionRules $definitionRules Правила валидации.
     *
     * @return void
     */
    public function __construct(
        private readonly CardSetRepository $cardSetRepository,
        private readonly CardDefinitionRepository $definitionRepository,
        private readonly CardDefinitionRules $definitionRules,
    ) {
    }

    /**
     * Определение по id.
     *
     * @param int $id Идентификатор.
     * @param bool $includeInactive Включая выключенные.
     *
     * @return CardDefinitionRecord Запись.
     */
    public function getDefinition(int $id, bool $includeInactive = false): CardDefinitionRecord
    {
        $record = $this->definitionRepository->getById($id);
        if ($includeInactive) {
            return $record;
        }

        if (!$record->isActive()) {
            throw new CardNotFoundException('Card definition was not found');
        }

        $set = $this->cardSetRepository->getById($record->getSetId());
        if (!$set->isActive()) {
            throw new CardNotFoundException('Card definition was not found');
        }

        return $record;
    }

    /**
     * Возвращает определения по списку id.
     *
     * @param array<int, int> $ids Идентификаторы.
     * @param bool $includeInactive Включать выключенные определения и наборы.
     *
     * @return array<int, CardDefinitionRecord> Записи по id.
     */
    public function findByIds(array $ids, bool $includeInactive = true): array
    {
        $records = $this->definitionRepository->findByIds($ids);
        if ($includeInactive) {
            return $records;
        }

        $setIds = [];
        foreach ($records as $record) {
            $setIds[$record->getSetId()] = $record->getSetId();
        }

        $sets = $this->cardSetRepository->findByIds(array_values($setIds));
        $active = [];
        foreach ($records as $record) {
            $set = $sets[$record->getSetId()] ?? null;
            if ($record->isActive() && $set !== null && $set->isActive()) {
                $active[$record->getId()] = $record;
            }
        }

        return $active;
    }

    /**
     * Страница активных определений активных наборов.
     *
     * @param CardDefinitionQuery $query Фильтр.
     *
     * @return array<int, CardDefinitionRecord> Записи.
     */
    public function findDefinitionPage(CardDefinitionQuery $query): array
    {
        $setIds = $this->resolveSetIds($query);
        if ($setIds === []) {
            return [];
        }

        return $this->definitionRepository->findPage($query, $setIds);
    }

    /**
     * Количество активных определений.
     *
     * @param CardDefinitionQuery $query Фильтр.
     *
     * @return int Всего.
     */
    public function countDefinitionPage(CardDefinitionQuery $query): int
    {
        $setIds = $this->resolveSetIds($query);
        if ($setIds === []) {
            return 0;
        }

        return $this->definitionRepository->countPage($query, $setIds);
    }

    /**
     * Создаёт определение карты.
     *
     * @param RequestActor $actor Актор.
     * @param CardDefinitionNew $new Вход.
     *
     * @return CardDefinitionRecord Созданное определение.
     */
    public function createDefinition(RequestActor $actor, CardDefinitionNew $new): CardDefinitionRecord
    {
        $set = $this->cardSetRepository->getById($new->getSetId());
        if (!$set->isActive()) {
            throw new CardInvalidException('Card set is inactive');
        }

        $this->assertOwner($set, $actor);
        $payload = $this->definitionRules->prepareCreate($set, $new);
        $definitionId = $this->definitionRepository->add(
            $set->getId(),
            $payload['form'],
            $payload['types'],
            $payload['name'],
            $payload['fields'],
            $payload['imageId'],
        );

        return $this->definitionRepository->getById($definitionId);
    }

    /**
     * Обновляет определение карты.
     *
     * @param RequestActor $actor Актор.
     * @param int $definitionId Определение.
     * @param CardDefinitionPatch $patch Полная форма.
     *
     * @return CardDefinitionRecord Обновлённое определение.
     */
    public function updateDefinition(
        RequestActor $actor,
        int $definitionId,
        CardDefinitionPatch $patch,
    ): CardDefinitionRecord {
        $current = $this->definitionRepository->getById($definitionId);
        if (!$current->isActive()) {
            throw new CardInvalidException('Card definition is inactive');
        }

        $set = $this->cardSetRepository->getById($current->getSetId());
        if (!$set->isActive()) {
            throw new CardInvalidException('Card set is inactive');
        }

        $this->assertOwner($set, $actor);
        $payload = $this->definitionRules->prepareUpdate($set, $current, $patch);
        $this->definitionRepository->update(
            $definitionId,
            $payload['form'],
            $payload['types'],
            $payload['name'],
            $payload['fields'],
            $payload['imageId'],
        );

        return $this->definitionRepository->getById($definitionId);
    }

    /**
     * Мягко выключает определение владельцем набора.
     *
     * @param RequestActor $actor Актор.
     * @param int $definitionId Определение.
     *
     * @return void
     */
    public function deactivateDefinition(RequestActor $actor, int $definitionId): void
    {
        $current = $this->definitionRepository->getById($definitionId);
        $set = $this->cardSetRepository->getById($current->getSetId());
        $this->assertOwner($set, $actor);
        if (!$current->isActive()) {
            return;
        }

        $this->definitionRepository->setActive($definitionId, false);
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
     * Возвращает активные наборы для фильтра определений.
     *
     * @param CardDefinitionQuery $query Фильтр.
     *
     * @return array<int, int> Id активных наборов.
     */
    private function resolveSetIds(CardDefinitionQuery $query): array
    {
        if ($query->setId !== null) {
            $set = $this->cardSetRepository->getById($query->setId);
            if (!$set->isActive()) {
                throw new CardNotFoundException('Card set was not found');
            }

            return [$query->setId];
        }

        if ($query->ruleset !== null && trim($query->ruleset) !== '') {
            return $this->cardSetRepository->findActiveIdsByRuleset(trim($query->ruleset));
        }

        return $this->allActiveSetIds();
    }

    /**
     * Курсорно собирает id всех активных наборов.
     *
     * @return array<int, int> Id.
     */
    private function allActiveSetIds(): array
    {
        $ids = [];
        $afterSetId = 0;
        while (true) {
            $page = $this->cardSetRepository->findActiveAfter($afterSetId, self::CURSOR_PAGE);
            foreach ($page as $set) {
                $ids[] = $set->getId();
                $afterSetId = $set->getId();
            }

            if (count($page) < self::CURSOR_PAGE) {
                return $ids;
            }
        }
    }
}
