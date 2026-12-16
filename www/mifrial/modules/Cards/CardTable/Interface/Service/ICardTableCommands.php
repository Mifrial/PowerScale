<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Публичный порт базовых игровых команд стола.
 */
interface ICardTableCommands
{
    /**
     * Перемешивает колоду.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $zoneId Зона.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function shuffleDeck(
        RequestActor $actor,
        int $tableId,
        int $zoneId,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Перемещает карту между зонами или внутри зоны.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     * @param int $targetZoneId Целевая зона.
     * @param int $targetPosition Позиция.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function moveCard(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        int $targetZoneId,
        int $targetPosition,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Берёт верх своей колоды в руку.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $deckZoneId Колода.
     * @param int $handZoneId Рука.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function drawTop(
        RequestActor $actor,
        int $tableId,
        int $deckZoneId,
        int $handZoneId,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Меняет поворот карты.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     * @param bool $rotated Повёрнута.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function rotateCard(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        bool $rotated,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Переворачивает карту.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     * @param bool $faceUp Лицом вверх.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function flipCard(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        bool $faceUp,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Передаёт карту из своей руки другому стулу.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     * @param int $targetZoneId Целевая рука.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function transferCard(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        int $targetZoneId,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Раздаёт верхнюю карту общей колоды в чужую руку.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $deckZoneId Общая колода.
     * @param int $targetZoneId Целевая рука.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function dealFromSharedDeck(
        RequestActor $actor,
        int $tableId,
        int $deckZoneId,
        int $targetZoneId,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Переводит маркер хода.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $targetSeatId Целевой стул.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setTurn(
        RequestActor $actor,
        int $tableId,
        int $targetSeatId,
        int $expectedVersion,
    ): CardTableCommandMeta;
}
