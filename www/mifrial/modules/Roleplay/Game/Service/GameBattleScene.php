<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * Опциональная связь боя со сценой.
 *
 * Сцена и бой независимы: связь нужна только затем, чтобы «добавить в бой»
 * и «добавить в сцену» шли через один слой фигур. Оба метода вызываются
 * внутри транзакции боевой команды, поэтому отдельная проверка прав актора
 * здесь не нужна — её уже сделал боевой сценарий.
 */
final class GameBattleScene
{
    private const LINKABLE_PHASES = ['preparing', 'active'];

    /**
     * Создаёт связь.
     *
     * @param GameSceneRepository $scenes Сцены.
     * @param GameSceneState $state Фазы сцены.
     * @param GameSceneParticipantSync $participants Синхронизация состава.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneRepository $scenes,
        private readonly GameSceneState $state,
        private readonly GameSceneParticipantSync $participants,
    ) {
    }

    /**
     * Проверяет сцену и переводит её в `active` для старта боя.
     *
     * `draft` не привязывается: позиций ещё нет. `finished` закрыт.
     *
     * @param int $gameId Игра боя.
     * @param int $sceneId Сцена.
     *
     * @return GameSceneRecord Сцена после активации.
     *
     * @throws GameInvalidException Если сцена чужая или не готова.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function link(int $gameId, int $sceneId): GameSceneRecord
    {
        $scene = $this->scenes->getById($sceneId);
        if ($scene->getGameId() !== $gameId) {
            throw new GameInvalidException('Game battle scene belongs to another game');
        }

        if (!in_array($scene->getStatus(), self::LINKABLE_PHASES, true)) {
            throw new GameInvalidException('Game battle scene is not ready');
        }

        return $this->state->activate($sceneId);
    }

    /**
     * Завершает сцену после конца боя.
     *
     * Сцену из другой игры не трогаем: связь боя проверена при старте, но
     * запись могла переехать между играми. Неактивную сцену закрывать нечего:
     * `draft` и `preparing` остаются ведущему.
     *
     * @param int $gameId Игра боя.
     * @param int $sceneId Сцена.
     *
     * @return void
     *
     * @throws GameInvalidException Если сцена чужая.
     * @throws GameNotFoundException Если сцены нет.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function finish(int $gameId, int $sceneId): void
    {
        $scene = $this->scenes->getById($sceneId);
        if ($scene->getGameId() !== $gameId) {
            throw new GameInvalidException('Game battle scene belongs to another game');
        }

        $this->state->finish($sceneId);
    }

    /**
     * Добавляет новых участников боя на сцену и снимает ушедших.
     *
     * @param int $gameId Игра боя.
     * @param int $sceneId Сцена после `link()`.
     * @param list<array{type: string, id: int}> $before Прежний состав боя.
     * @param list<array{type: string, id: int}> $after Новый состав боя.
     *
     * @return void
     *
     * @throws GameInvalidException Если сцена чужая или участник недопустим.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function syncParticipants(int $gameId, int $sceneId, array $before, array $after): void
    {
        $scene = $this->scenes->getById($sceneId);
        if ($scene->getGameId() !== $gameId) {
            throw new GameInvalidException('Game battle scene belongs to another game');
        }

        if (!in_array($scene->getStatus(), self::LINKABLE_PHASES, true)) {
            throw new GameInvalidException('Game battle scene is not ready');
        }

        $this->participants->sync($scene, $before, $after);
    }
}
