<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Interface\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryNew;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryRecord;
use Mifrial\Cards\CardDeck\Dto\CardDeckNew;
use Mifrial\Cards\CardDeck\Dto\CardDeckQuery;
use Mifrial\Cards\CardDeck\Dto\CardDeckRecord;
use Mifrial\Cards\CardDeck\Exception\CardDeckDeniedException;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Публичный порт колод карт.
 */
interface ICardDecks
{
    /**
     * Колода по id.
     *
     * @param int $id Идентификатор.
     * @param bool $includeInactive Включая выключенные.
     *
     * @return CardDeckRecord Запись.
     *
     * @throws CardNotFoundException Если строки нет или колода скрыта.
     */
    public function getDeck(int $id, bool $includeInactive = false): CardDeckRecord;

    /**
     * Страница активных колод.
     *
     * @param CardDeckQuery $query Фильтр.
     *
     * @return array<int, CardDeckRecord> Записи.
     */
    public function findDeckPage(CardDeckQuery $query): array;

    /**
     * Количество активных колод по фильтру.
     *
     * @param CardDeckQuery $query Фильтр.
     *
     * @return int Всего.
     */
    public function countDeckPage(CardDeckQuery $query): int;

    /**
     * Весь состав колоды по id ASC.
     *
     * @param int $deckId Колода.
     *
     * @return array<int, CardDeckEntryRecord> Записи.
     */
    public function findDeckEntries(int $deckId): array;

    /**
     * Создаёт колоду от имени актора.
     *
     * @param RequestActor $actor Актор.
     * @param CardDeckNew $new Поля.
     *
     * @return CardDeckRecord Созданная колода.
     *
     * @throws CardInvalidException Если имя или тип недопустимы.
     * @throws CardNotFoundException Если системы правил нет.
     */
    public function createDeck(RequestActor $actor, CardDeckNew $new): CardDeckRecord;

    /**
     * Переименовывает колоду владельцем.
     *
     * @param RequestActor $actor Актор.
     * @param int $deckId Колода.
     * @param string $name Новое имя.
     *
     * @return CardDeckRecord Обновлённая колода.
     *
     * @throws CardNotFoundException Если колоды нет.
     * @throws CardDeckDeniedException Если актор не владелец.
     * @throws CardInvalidException Если колода выключена или имя неверно.
     */
    public function updateDeck(RequestActor $actor, int $deckId, string $name): CardDeckRecord;

    /**
     * Мягко выключает колоду владельцем.
     *
     * @param RequestActor $actor Актор.
     * @param int $deckId Колода.
     *
     * @return void
     *
     * @throws CardNotFoundException Если колоды нет.
     * @throws CardDeckDeniedException Если актор не владелец.
     */
    public function deactivateDeck(RequestActor $actor, int $deckId): void;

    /**
     * Полностью заменяет состав колоды владельцем.
     *
     * @param RequestActor $actor Актор.
     * @param int $deckId Колода.
     * @param array<int, CardDeckEntryNew> $entries Новый состав.
     *
     * @return void
     *
     * @throws CardNotFoundException Если колоды нет.
     * @throws CardDeckDeniedException Если актор не владелец.
     * @throws CardInvalidException Если состав или тип недопустимы.
     */
    public function replaceDeckEntries(RequestActor $actor, int $deckId, array $entries): void;
}
