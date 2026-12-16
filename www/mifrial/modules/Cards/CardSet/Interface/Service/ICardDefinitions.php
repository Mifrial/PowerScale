<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Interface\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardSet\Dto\CardDefinitionNew;
use Mifrial\Cards\CardSet\Dto\CardDefinitionPatch;
use Mifrial\Cards\CardSet\Dto\CardDefinitionQuery;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Exception\CardSetDeniedException;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Порт определений карт.
 */
interface ICardDefinitions
{
    /**
     * Определение по id.
     *
     * @param int $id Идентификатор.
     * @param bool $includeInactive Включая выключенные и наборы.
     *
     * @return CardDefinitionRecord Запись.
     *
     * @throws CardNotFoundException Если строки нет или она скрыта.
     */
    public function getDefinition(int $id, bool $includeInactive = false): CardDefinitionRecord;

    /**
     * Возвращает определения по списку id.
     *
     * @param array<int, int> $ids Идентификаторы.
     * @param bool $includeInactive Включать выключенные определения и наборы.
     *
     * @return array<int, CardDefinitionRecord> Записи по id.
     */
    public function findByIds(array $ids, bool $includeInactive = true): array;

    /**
     * Страница активных определений активных наборов.
     *
     * @param CardDefinitionQuery $query Фильтр.
     *
     * @return array<int, CardDefinitionRecord> Записи.
     */
    public function findDefinitionPage(CardDefinitionQuery $query): array;

    /**
     * Все активные определения активных наборов системы правил.
     *
     * @param string $ruleset Код системы правил.
     *
     * @return array<int, CardDefinitionRecord> Записи по id ASC.
     */
    public function findActiveByRuleset(string $ruleset): array;

    /**
     * Количество активных определений.
     *
     * @param CardDefinitionQuery $query Фильтр.
     *
     * @return int Всего.
     */
    public function countDefinitionPage(CardDefinitionQuery $query): int;

    /**
     * Создаёт определение карты.
     *
     * @param RequestActor $actor Актор.
     * @param CardDefinitionNew $new Вход.
     *
     * @return CardDefinitionRecord Созданное определение.
     *
     * @throws CardNotFoundException Если набора нет.
     * @throws CardSetDeniedException Если актор не владелец набора.
     * @throws CardInvalidException Если данные или система недопустимы.
     */
    public function createDefinition(RequestActor $actor, CardDefinitionNew $new): CardDefinitionRecord;

    /**
     * Обновляет определение карты.
     *
     * @param RequestActor $actor Актор.
     * @param int $definitionId Определение.
     * @param CardDefinitionPatch $patch Полная форма.
     *
     * @return CardDefinitionRecord Обновлённое определение.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardSetDeniedException Если актор не владелец набора.
     * @throws CardInvalidException Если данные недопустимы.
     */
    public function updateDefinition(
        RequestActor $actor,
        int $definitionId,
        CardDefinitionPatch $patch,
    ): CardDefinitionRecord;

    /**
     * Мягко выключает определение владельцем набора.
     *
     * @param RequestActor $actor Актор.
     * @param int $definitionId Определение.
     *
     * @return void
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardSetDeniedException Если актор не владелец набора.
     */
    public function deactivateDefinition(RequestActor $actor, int $definitionId): void;
}
