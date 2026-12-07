<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Dto\GameMapRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameMapRepository;

/**
 * Видимость и права набора карт игры.
 */
final class GameMapAccess
{
    /**
     * Создаёт проверки.
     *
     * @param GameAccess $gameAccess Общие права игры.
     * @param GameMapRepository $maps Набор карт.
     *
     * @return void
     */
    public function __construct(
        private readonly GameAccess $gameAccess,
        private readonly GameMapRepository $maps,
    ) {
    }

    /**
     * Игра для чтения набора.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     *
     * @return GameRecord Строка.
     *
     * @throws GameNotFoundException Если игра скрыта.
     */
    public function requireGameForView(RequestActor $actor, int $gameId): GameRecord
    {
        return $this->gameAccess->visible(
            $gameId,
            $actor->getUserId(),
            $actor->hasKey(GamePermissionKeys::VIEW_ALL),
        );
    }

    /**
     * Игра для управления набором.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     *
     * @return GameRecord Строка.
     *
     * @throws GameNotFoundException Если скрыта.
     * @throws GameInvalidException Если завершена.
     * @throws ActionException Если прав нет.
     */
    public function requireGameForWrite(RequestActor $actor, int $gameId): GameRecord
    {
        $game = $this->requireGameForView($actor, $gameId);
        $this->gameAccess->assertOpen($game);
        $this->gameAccess->assertWriter(
            $game,
            $actor->getUserId(),
            $actor->hasKey(GamePermissionKeys::EDIT_ALL),
        );

        return $game;
    }

    /**
     * Видит ли актор скрытые карты набора.
     *
     * @param RequestActor $actor Актор.
     * @param GameRecord $game Игра.
     *
     * @return bool Флаг.
     */
    public function isMaster(RequestActor $actor, GameRecord $game): bool
    {
        return $this->gameAccess->canWrite(
            $game,
            $actor->getUserId(),
            $actor->hasKey(GamePermissionKeys::EDIT_ALL),
        );
    }

    /**
     * Строка набора, видимая актору.
     *
     * @param RequestActor $actor Актор.
     * @param GameRecord $game Игра.
     * @param int $mapRowId Строка.
     *
     * @return GameMapRecord Строка.
     *
     * @throws GameNotFoundException Если строки нет или она скрыта.
     */
    public function requireRowForView(RequestActor $actor, GameRecord $game, int $mapRowId): GameMapRecord
    {
        $record = $this->maps->getById($game->getId(), $mapRowId);
        if (!$this->isMaster($actor, $game) && $record->getVisibility() !== 'all') {
            throw new GameNotFoundException('Game map was not found');
        }

        return $record;
    }
}
