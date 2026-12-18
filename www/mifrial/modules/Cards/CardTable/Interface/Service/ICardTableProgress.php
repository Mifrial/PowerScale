<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Порт раунда и подписи фазы стола.
 */
interface ICardTableProgress
{
    /**
     * Меняет номер раунда.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param mixed $round Номер.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setRound(
        RequestActor $actor,
        int $tableId,
        mixed $round,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Меняет подпись фазы.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param string $phase Подпись.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setPhase(
        RequestActor $actor,
        int $tableId,
        string $phase,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;
}
