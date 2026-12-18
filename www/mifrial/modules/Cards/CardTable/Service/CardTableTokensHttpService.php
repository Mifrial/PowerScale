<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardTable\Service;

use Mifrial\Cards\CardTable\Dto\Action\ConvertCardTableTokenInput;
use Mifrial\Cards\CardTable\Dto\Action\CreateCardTableTokenInput;
use Mifrial\Cards\CardTable\Dto\Action\DeleteCardTableTokenInput;
use Mifrial\Cards\CardTable\Interface\Service\ICardTableTokens;
use Mifrial\Core\User\Interface\Service\IUserAccess;

/**
 * HTTP-сценарии фишек и копий.
 */
final class CardTableTokensHttpService
{
    /**
     * Создаёт сценарий.
     *
     * @param IUserAccess $userAccess Guard.
     * @param ICardTableTokens $tokens Фишки.
     * @param CardTableHttpResponder $responder Пост-обработка HTTP.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly ICardTableTokens $tokens,
        private readonly CardTableHttpResponder $responder,
    ) {
    }

    /**
     * Создаёт фишку или копию.
     *
     * @param CreateCardTableTokenInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function createToken(CreateCardTableTokenInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->tokens->createToken(
            $actor,
            $input->id,
            $input->definitionId,
            $input->sourceInstanceId,
            $input->targetZoneId,
            $input->overrides,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Удаляет фишку.
     *
     * @param DeleteCardTableTokenInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function deleteToken(DeleteCardTableTokenInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->tokens->deleteToken(
            $actor,
            $input->id,
            $input->cardId,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }

    /**
     * Превращает фишку в карту.
     *
     * @param ConvertCardTableTokenInput $input Вход.
     *
     * @return array<string, mixed> JSON.
     */
    public function convertToken(ConvertCardTableTokenInput $input): array
    {
        $actor = $this->userAccess->requireActor();
        $meta = $this->tokens->convertToken(
            $actor,
            $input->id,
            $input->cardId,
            $input->expectedVersion,
            $input->seatId,
        );

        return $this->responder->afterCommand($actor, $meta, $input->seatId);
    }
}
