<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Bestiary\Interface\Service\IBestiaryGameScope;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;

/**
 * Игровая область бестиария: ведущий, открытость и метки правил игры.
 */
final class GameBestiaryScope implements IBestiaryGameScope
{
    /**
     * Создаёт сценарий.
     *
     * @param IGames $games Строки игр.
     * @param GameMemberRepository $members Участники.
     *
     * @return void
     */
    public function __construct(
        private readonly IGames $games,
        private readonly GameMemberRepository $members,
    ) {
    }

    /**
     * Владелец или gm игры.
     *
     * @param int $gameId Игра.
     * @param int $userId Пользователь.
     *
     * @return bool true, если ведущий.
     */
    public function isGameEditor(int $gameId, int $userId): bool
    {
        try {
            $game = $this->games->get($gameId);
            if ($game->getOwnerId() === $userId) {
                return true;
            }

            return $this->members->getByPair($gameId, $userId)->getRole() === 'gm';
        } catch (GameNotFoundException) {
            return false;
        }
    }

    /**
     * Игра ещё не завершена.
     *
     * @param int $gameId Игра.
     *
     * @return bool true, если доработки открыты.
     */
    public function isGameOpen(int $gameId): bool
    {
        try {
            $game = $this->games->get($gameId);
        } catch (GameNotFoundException) {
            return false;
        }

        return !$game->isCompleted();
    }

    /**
     * Мир, код мира и ревизия правил игры.
     *
     * @param int $gameId Игра.
     *
     * @return array{spaceId: int, spaceCode: string, revision: int}|null Метки или null, если игры нет.
     */
    public function gameRules(int $gameId): ?array
    {
        try {
            $game = $this->games->get($gameId);
        } catch (GameNotFoundException) {
            return null;
        }

        return [
            'spaceId' => $game->getSpaceId(),
            'spaceCode' => $game->getSpaceCode(),
            'revision' => $game->getRulesRevision(),
        ];
    }
}
