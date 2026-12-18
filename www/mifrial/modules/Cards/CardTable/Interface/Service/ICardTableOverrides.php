<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Порт оверрайдов полей экземпляра карты.
 */
interface ICardTableOverrides
{
    /**
     * Устанавливает или заменяет оверрайд поля.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Экземпляр.
     * @param string $field Код поля.
     * @param mixed $value Значение.
     * @param string $until Подпись срока.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function setOverride(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        string $field,
        mixed $value,
        string $until,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Снимает оверрайд поля.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $cardId Экземпляр.
     * @param string $field Код поля.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function removeOverride(
        RequestActor $actor,
        int $tableId,
        int $cardId,
        string $field,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;
}
