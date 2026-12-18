<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Порт массовых атомарных команд стола.
 */
interface ICardTableBulk
{
    /**
     * Разворачивает все повёрнутые карты своих зон.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function untapMine(
        RequestActor $actor,
        int $tableId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Переносит всю свою руку в своё кладбище.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $handZoneId Рука.
     * @param int $graveyardZoneId Кладбище.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function resetHand(
        RequestActor $actor,
        int $tableId,
        int $handZoneId,
        int $graveyardZoneId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;
}
