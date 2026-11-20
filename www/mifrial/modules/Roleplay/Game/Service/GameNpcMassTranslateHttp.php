<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Core\User\Interface\Service\IUserAccess;
use Mifrial\Roleplay\Game\Dto\Action\TranslateGameNpcsInput;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;

/**
 * HTTP-фасад массового перевода NPC: права, параметры и guard сессии.
 */
final class GameNpcMassTranslateHttp
{
    /**
     * Создаёт фасад.
     *
     * @param IUserAccess $userAccess Актор.
     * @param IGames $games Игра и роль.
     * @param GameNpcMassTranslate $massTranslate Батч.
     * @param GameSessionRepository $sessionRepository Сессии.
     *
     * @return void
     */
    public function __construct(
        private readonly IUserAccess $userAccess,
        private readonly IGames $games,
        private readonly GameNpcMassTranslate $massTranslate,
        private readonly GameSessionRepository $sessionRepository,
    ) {
    }

    /**
     * Переводит один батч.
     *
     * Guard повторяется на каждом вызове: между батчами могут стартовать сессию.
     *
     * @param TranslateGameNpcsInput $input JSON.
     *
     * @return array<string, mixed> Итог батча.
     *
     * @throws ActionException AUTH_REQUIRED или INVALID_PARAMS.
     * @throws GameInvalidException Если открыта сессия или игра completed.
     * @throws GameNotFoundException Если нет игры или права.
     */
    public function translateNpcs(TranslateGameNpcsInput $input): array
    {
        $this->assertEditor($input->gameId);
        $this->assertParams($input);
        $this->assertNoSession($input->gameId);

        return $this->massTranslate->translateBatch($input->gameId, $input->cursorNpcId, $input->limit)->toJson();
    }

    /**
     * game.edit этой игры или game.edit_all.
     *
     * @param int $gameId Игра.
     *
     * @return void
     *
     * @throws ActionException AUTH_REQUIRED.
     * @throws GameNotFoundException Если права нет.
     */
    private function assertEditor(int $gameId): void
    {
        $actor = $this->userAccess->requireActor();
        if ($actor->hasKey(GamePermissionKeys::EDIT_ALL)) {
            return;
        }

        $game = $this->games->get($gameId);
        $keys = GamePermissionKeys::keysFor(
            $game->getOwnerId() === $actor->getUserId(),
            $this->roleOf($gameId, $actor->getUserId()),
        );
        if (!in_array(GamePermissionKeys::EDIT, $keys, true)) {
            throw new GameNotFoundException();
        }
    }

    /**
     * Роль строки участника или null.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     *
     * @return string|null gm, player или null.
     */
    private function roleOf(int $gameId, int $actorUserId): ?string
    {
        try {
            return $this->games->getMember($gameId, $actorUserId)->getRole();
        } catch (GameNotFoundException) {
            return null;
        }
    }

    /**
     * Лимит 1..50 и неотрицательный курсор.
     *
     * @param TranslateGameNpcsInput $input JSON.
     *
     * @return void
     *
     * @throws ActionException INVALID_PARAMS.
     */
    private function assertParams(TranslateGameNpcsInput $input): void
    {
        if ($input->limit < 1 || $input->limit > 50) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: limit');
        }

        if ($input->cursorNpcId < 0) {
            throw new ActionException('INVALID_PARAMS', 'Invalid parameter: cursorNpcId');
        }
    }

    /**
     * Сессию нельзя открыть на время перевода.
     *
     * @param int $gameId Игра.
     *
     * @return void
     *
     * @throws GameInvalidException Если сессия открыта.
     */
    private function assertNoSession(int $gameId): void
    {
        if ($this->sessionRepository->findSessionId($gameId) !== null) {
            throw new GameInvalidException('Cannot translate NPCs during a session');
        }
    }
}
