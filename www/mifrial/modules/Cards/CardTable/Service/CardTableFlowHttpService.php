<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardTable\Dto\Action\PopCardTableStackInput;
use Mifrial\Cards\CardTable\Dto\Action\PushCardTableStackInput;
use Mifrial\Cards\CardTable\Dto\Action\ResetCardTableHandInput;
use Mifrial\Cards\CardTable\Dto\Action\SetCardTablePhaseInput;
use Mifrial\Cards\CardTable\Dto\Action\SetCardTableRoundInput;
use Mifrial\Cards\CardTable\Dto\Action\StackToGraveyardInput;
use Mifrial\Cards\CardTable\Dto\Action\UntapCardTableMineInput;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableBulk;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableProgress;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableStack;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * HTTP-сценарии стека, массовых команд и прогресса стола.
 */
final class CardTableFlowHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard.
     * @param ICardTableStack $stack Стек.
     * @param ICardTableBulk $bulk Массовые команды.
     * @param ICardTableProgress $progress Раунд и фаза.
     * @param CardTableHttpResponder $responder Пост-обработка HTTP.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICardTableStack $stack,
        private readonly ICardTableBulk $bulk,
        private readonly ICardTableProgress $progress,
        private readonly CardTableHttpResponder $responder,
    ) {
    }

    /**
     * Кладёт карту в стек.
     *
     * @param PushCardTableStackInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function pushToStack(PushCardTableStackInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->stack->pushToStack(
            $actor,
            $input->id,
            $input->cardId,
            $input->stackZoneId,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Снимает верхнюю карту стека.
     *
     * @param PopCardTableStackInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function popFromStack(PopCardTableStackInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->stack->popFromStack(
            $actor,
            $input->id,
            $input->stackZoneId,
            $input->targetZoneId,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Переносит стек в кладбище.
     *
     * @param StackToGraveyardInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function stackToGraveyard(StackToGraveyardInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->stack->stackToGraveyard(
            $actor,
            $input->id,
            $input->stackZoneId,
            $input->graveyardZoneId,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Разворачивает мои карты.
     *
     * @param UntapCardTableMineInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function untapMine(UntapCardTableMineInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->bulk->untapMine($actor, $input->id, $input->expectedVersion, $input->seatId);

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Сбрасывает руку в кладбище.
     *
     * @param ResetCardTableHandInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function resetHand(ResetCardTableHandInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->bulk->resetHand(
            $actor,
            $input->id,
            $input->handZoneId,
            $input->graveyardZoneId,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Меняет раунд.
     *
     * @param SetCardTableRoundInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function setRound(SetCardTableRoundInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->progress->setRound(
            $actor,
            $input->id,
            $input->round,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Меняет фазу.
     *
     * @param SetCardTablePhaseInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function setPhase(SetCardTablePhaseInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->progress->setPhase(
            $actor,
            $input->id,
            $input->phase,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }
}
