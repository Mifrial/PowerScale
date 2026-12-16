<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Interface\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardSet\Dto\CardSetNew;
use Mifrial\Cards\CardSet\Dto\CardSetQuery;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Cards\CardSet\Exception\CardSetDeniedException;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Порт наборов карт и их публичного чтения.
 */
interface ICardSets
{
    /**
     * Набор по id.
     *
     * @param int $id Идентификатор.
     * @param bool $includeInactive Включая выключенные.
     *
     * @return CardSetRecord Запись.
     *
     * @throws CardNotFoundException Если строки нет или набор выключен.
     */
    public function getSet(int $id, bool $includeInactive = false): CardSetRecord;

    /**
     * Возвращает наборы по списку id.
     *
     * @param array<int, int> $ids Идентификаторы.
     * @param bool $includeInactive Включать выключенные наборы.
     *
     * @return array<int, CardSetRecord> Записи по id.
     */
    public function findByIds(array $ids, bool $includeInactive = true): array;

    /**
     * Страница активных наборов.
     *
     * @param CardSetQuery $query Фильтр.
     *
     * @return array<int, CardSetRecord> Записи.
     */
    public function findSetPage(CardSetQuery $query): array;

    /**
     * Количество активных наборов.
     *
     * @param CardSetQuery $query Фильтр.
     *
     * @return int Всего.
     */
    public function countSetPage(CardSetQuery $query): int;

    /**
     * Создаёт набор от имени актора.
     *
     * @param RequestActor $actor Актор.
     * @param CardSetNew $new Поля.
     *
     * @return CardSetRecord Созданный набор.
     *
     * @throws CardInvalidException Если система неактивна или имя неверно.
     * @throws CardNotFoundException Если системы нет.
     */
    public function createSet(RequestActor $actor, CardSetNew $new): CardSetRecord;

    /**
     * Переименовывает набор владельцем.
     *
     * @param RequestActor $actor Актор.
     * @param int $setId Набор.
     * @param string $name Новое имя.
     *
     * @return CardSetRecord Обновлённый набор.
     *
     * @throws CardNotFoundException Если набора нет.
     * @throws CardSetDeniedException Если актор не владелец.
     * @throws CardInvalidException Если набор выключен или имя неверно.
     */
    public function updateSet(RequestActor $actor, int $setId, string $name): CardSetRecord;

    /**
     * Мягко выключает набор владельцем.
     *
     * @param RequestActor $actor Актор.
     * @param int $setId Набор.
     *
     * @return void
     *
     * @throws CardNotFoundException Если набора нет.
     * @throws CardSetDeniedException Если актор не владелец.
     */
    public function deactivateSet(RequestActor $actor, int $setId): void;
}
