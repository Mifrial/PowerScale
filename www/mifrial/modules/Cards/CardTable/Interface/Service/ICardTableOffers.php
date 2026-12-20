<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Interface\Service;

use Mifrial\Cards\CardTable\Dto\CardTableCommandMeta;
use Mifrial\Core\Kernel\Dto\RequestActor;

/**
 * Публичный порт показа карт из руки и заявок на них.
 */
interface ICardTableOffers
{
    /**
     * Показывает выбранные карты руки другому стулу или всем.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param array<int, int> $cardIds Карты своей руки.
     * @param int|null $targetSeatId Целевой стул (null — всем).
     * @param bool $faceUp Лицом вверх.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function showHand(
        RequestActor $actor,
        int $tableId,
        array $cardIds,
        ?int $targetSeatId,
        bool $faceUp,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Оставляет заявку на показанную карту.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $offerId Показ.
     * @param string $kind Вид заявки take|play.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function claimOffer(
        RequestActor $actor,
        int $tableId,
        int $offerId,
        string $kind,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Подтверждает или отклоняет заявку на свою показанную карту.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $offerId Показ.
     * @param bool $accept Подтвердить.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function resolveOfferClaim(
        RequestActor $actor,
        int $tableId,
        int $offerId,
        bool $accept,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Убирает показ карты.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $offerId Показ.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function cancelOffer(
        RequestActor $actor,
        int $tableId,
        int $offerId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;

    /**
     * Убирает все показы активного стула.
     *
     * @param RequestActor $actor Актор.
     * @param int $tableId Стол.
     * @param int $expectedVersion Версия.
     * @param int|null $seatId Активный стул.
     *
     * @return CardTableCommandMeta Метаданные.
     */
    public function cancelOffers(
        RequestActor $actor,
        int $tableId,
        int $expectedVersion,
        ?int $seatId = null,
    ): CardTableCommandMeta;
}
