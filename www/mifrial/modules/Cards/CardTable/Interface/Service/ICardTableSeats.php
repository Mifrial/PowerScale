<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Публичный порт стульев, резервов, дек и сетапа стола.
 */
interface ICardTableSeats
{
    /**
     * Добавляет стул.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $position Позиция.
     * @param int|null $reservedUserId Резерв.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function addSeat(
        RequestActor $actor,
        int $tableId,
        int $position,
        ?int $reservedUserId,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Удаляет свободный стул.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $seatId Стул.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function removeSeat(
        RequestActor $actor,
        int $tableId,
        int $seatId,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Меняет резерв стула.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $seatId Стул.
     * @param int|null $reservedUserId Резерв.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setReservation(
        RequestActor $actor,
        int $tableId,
        int $seatId,
        ?int $reservedUserId,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Выбирает деку своего стула.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $seatId Стул.
     * @param int|null $deckId Дека.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setSeatDeck(
        RequestActor $actor,
        int $tableId,
        int $seatId,
        ?int $deckId,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Заменяет ручные выборы своего стула.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $seatId Стул.
     * @param mixed $zones Разобранные или сырые выборы зон.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setSeatSetup(
        RequestActor $actor,
        int $tableId,
        int $seatId,
        mixed $zones,
        int $expectedVersion,
    ): CardTableCommandMeta;

    /**
     * Заменяет ручные выборы табличных зон.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param mixed $zones Разобранные или сырые выборы зон.
     * @param int $expectedVersion Версия.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setTableSetup(
        RequestActor $actor,
        int $tableId,
        mixed $zones,
        int $expectedVersion,
    ): CardTableCommandMeta;
}
