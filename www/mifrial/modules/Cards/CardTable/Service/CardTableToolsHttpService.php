<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardTable\Dto\Action\AdjustCardTableCounterInput;
use Mifrial\Cards\CardTable\Dto\Action\CancelCardTableOfferInput;
use Mifrial\Cards\CardTable\Dto\Action\CancelCardTableOffersInput;
use Mifrial\Cards\CardTable\Dto\Action\ClaimCardTableOfferInput;
use Mifrial\Cards\CardTable\Dto\Action\LinkCardTableCardsInput;
use Mifrial\Cards\CardTable\Dto\Action\RemoveCardTableCounterInput;
use Mifrial\Cards\CardTable\Dto\Action\RemoveCardTableOverrideInput;
use Mifrial\Cards\CardTable\Dto\Action\ResolveCardTableOfferClaimInput;
use Mifrial\Cards\CardTable\Dto\Action\SetCardTableCounterInput;
use Mifrial\Cards\CardTable\Dto\Action\SetCardTableOverrideInput;
use Mifrial\Cards\CardTable\Dto\Action\ShowCardTableHandInput;
use Mifrial\Cards\CardTable\Dto\Action\UnlinkCardTableCardsInput;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableCounters;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableLinks;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOffers;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableOverrides;
use Mifrial\Core\Kernel\Value\Optional\OptionalInt;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * HTTP-сценарии счётчиков, оверрайдов и связей карт.
 */
final class CardTableToolsHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard.
     * @param ICardTableCounters $counters Счётчики.
     * @param ICardTableOverrides $overrides Оверрайды.
     * @param ICardTableLinks $links Связи.
     * @param ICardTableOffers $offers Показ карт и заявки.
     * @param CardTableHttpResponder $responder Пост-обработка HTTP.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICardTableCounters $counters,
        private readonly ICardTableOverrides $overrides,
        private readonly ICardTableLinks $links,
        private readonly ICardTableOffers $offers,
        private readonly CardTableHttpResponder $responder,
    ) {
    }

    /**
     * Устанавливает счётчик.
     *
     * @param SetCardTableCounterInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function setCounter(SetCardTableCounterInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->counters->setCounter(
            $actor,
            $input->id,
            $input->targetType,
            $this->optionalInt($input->targetId),
            $input->type,
            $input->count,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Меняет счётчик.
     *
     * @param AdjustCardTableCounterInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function adjustCounter(AdjustCardTableCounterInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->counters->adjustCounter(
            $actor,
            $input->id,
            $input->targetType,
            $this->optionalInt($input->targetId),
            $input->type,
            $input->delta,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Удаляет счётчик.
     *
     * @param RemoveCardTableCounterInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function removeCounter(RemoveCardTableCounterInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->counters->removeCounter(
            $actor,
            $input->id,
            $input->targetType,
            $this->optionalInt($input->targetId),
            $input->type,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Устанавливает оверрайд.
     *
     * @param SetCardTableOverrideInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function setOverride(SetCardTableOverrideInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->overrides->setOverride(
            $actor,
            $input->id,
            $input->cardId,
            $input->field,
            $input->value,
            $input->until,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Снимает оверрайд.
     *
     * @param RemoveCardTableOverrideInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function removeOverride(RemoveCardTableOverrideInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->overrides->removeOverride(
            $actor,
            $input->id,
            $input->cardId,
            $input->field,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Создаёт связь карт.
     *
     * @param LinkCardTableCardsInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function linkCard(LinkCardTableCardsInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->links->linkCard(
            $actor,
            $input->id,
            $input->parentInstanceId,
            $input->childInstanceId,
            $input->kind,
            $this->optionalInt($input->position),
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Удаляет связь карт.
     *
     * @param UnlinkCardTableCardsInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function unlinkCard(UnlinkCardTableCardsInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->links->unlinkCard(
            $actor,
            $input->id,
            $input->linkId,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Показывает карты руки.
     *
     * @param ShowCardTableHandInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function showHand(ShowCardTableHandInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->offers->showHand(
            $actor,
            $input->id,
            $input->cardIds,
            $input->targetSeatId,
            $input->faceUp,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Оставляет заявку на показанную карту.
     *
     * @param ClaimCardTableOfferInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function claimOffer(ClaimCardTableOfferInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->offers->claimOffer(
            $actor,
            $input->id,
            $input->offerId,
            $input->kind,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Подтверждает или отклоняет заявку.
     *
     * @param ResolveCardTableOfferClaimInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function resolveOfferClaim(ResolveCardTableOfferClaimInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->offers->resolveOfferClaim(
            $actor,
            $input->id,
            $input->offerId,
            $input->accept,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Убирает показ карты.
     *
     * @param CancelCardTableOfferInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function cancelOffer(CancelCardTableOfferInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->offers->cancelOffer(
            $actor,
            $input->id,
            $input->offerId,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Убирает все показы активного стула.
     *
     * @param CancelCardTableOffersInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function cancelOffers(CancelCardTableOffersInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->offers->cancelOffers($actor, $input->id, $input->expectedVersion, $input->seatId);

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Значение необязательного целого или null.
     *
     * @param OptionalInt $value Обёртка.
     *
     * @return int|null Значение.
     */
    private function optionalInt(OptionalInt $value): ?int
    {
        return $value->isPresent() ? $value->getValue() : null;
    }
}
