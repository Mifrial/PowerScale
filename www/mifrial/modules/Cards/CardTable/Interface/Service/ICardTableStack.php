<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Порт LIFO-стека без авторазрешения.
 */
interface ICardTableStack
{
    /**
     * Кладёт карту на верх стека.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Карта.
     * @param int $stackZoneId Зона стека.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function pushToStack(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        int $stackZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Снимает верхнюю карту стека.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $stackZoneId Зона стека.
     * @param int $targetZoneId Целевая зона.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function popFromStack(
        RequestActor $actor,
        int $tableId,
        int $stackZoneId,
        int $targetZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Переносит все карты стека в кладбище.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $stackZoneId Зона стека.
     * @param int $graveyardZoneId Кладбище.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function stackToGraveyard(
        RequestActor $actor,
        int $tableId,
        int $stackZoneId,
        int $graveyardZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;
}
