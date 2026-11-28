<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * Видимость и права игровой сцены.
 */
final class GameSceneAccess
{
    /**
     * Создаёт проверки.
     *
     * @param GameAccess $gameAccess Общие права игры.
     * @param GameSceneRepository $scenes Сцены.
     *
     * @return void
     */
    public function __construct(
        private readonly GameAccess $gameAccess,
        private readonly GameSceneRepository $scenes,
    ) {
    }

    /**
     * Строка игры для записи.
     *
     * @param RequestActor $actor Актор.
     * @param int $gameId Игра.
     *
     * @return GameRecord Строка.
     *
     * @throws GameNotFoundException Если скрыта.
     * @throws GameInvalidException Если завершена.
     */
    public function requireGameForWrite(RequestActor $actor, int $gameId): GameRecord
    {
        $game = $this->gameAccess->visible(
            $gameId,
            $actor->getUserId(),
            $actor->hasKey(GamePermissionKeys::VIEW_ALL),
        );
        $this->gameAccess->assertOpen($game);
        $this->gameAccess->assertWriter(
            $game,
            $actor->getUserId(),
            $actor->hasKey(GamePermissionKeys::EDIT_ALL),
        );

        return $game;
    }

    /**
     * Игра для чтения сцен.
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
     * Сцена для просмотра.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     *
     * @return GameSceneRecord Сцена.
     *
     * @throws GameNotFoundException Если нет.
     */
    public function requireSceneForView(RequestActor $actor, int $sceneId): GameSceneRecord
    {
        $scene = $this->scenes->getById($sceneId);
        $this->gameAccess->visible(
            $scene->getGameId(),
            $actor->getUserId(),
            $actor->hasKey(GamePermissionKeys::VIEW_ALL),
        );

        return $scene;
    }

    /**
     * Сцена для правки.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     *
     * @return GameSceneRecord Сцена.
     *
     * @throws GameNotFoundException Если нет.
     */
    public function requireSceneForEdit(RequestActor $actor, int $sceneId): GameSceneRecord
    {
        $scene = $this->scenes->getById($sceneId);
        $this->requireGameForWrite($actor, $scene->getGameId());

        return $scene;
    }

    /**
     * Может ли актор править сцену.
     *
     * @param RequestActor $actor Актор.
     * @param GameSceneRecord $scene Сцена.
     *
     * @return bool Флаг.
     *
     * @throws GameNotFoundException Если игра скрыта.
     */
    public function canEdit(RequestActor $actor, GameSceneRecord $scene): bool
    {
        $game = $this->gameAccess->visible(
            $scene->getGameId(),
            $actor->getUserId(),
            $actor->hasKey(GamePermissionKeys::VIEW_ALL),
        );

        return $this->gameAccess->canWrite(
            $game,
            $actor->getUserId(),
            $actor->hasKey(GamePermissionKeys::EDIT_ALL),
        );
    }

    /**
     * Требует права ведущего: владелец, gm или `game.edit_all`.
     *
     * @param RequestActor $actor Актор.
     * @param GameSceneRecord $scene Сцена.
     *
     * @return void
     *
     * @throws ActionException AUTH_DENIED.
     * @throws GameNotFoundException Если игра скрыта.
     */
    public function assertMaster(RequestActor $actor, GameSceneRecord $scene): void
    {
        if ($this->canEdit($actor, $scene)) {
            return;
        }

        throw new ActionException('AUTH_DENIED', 'Permission denied');
    }
}
