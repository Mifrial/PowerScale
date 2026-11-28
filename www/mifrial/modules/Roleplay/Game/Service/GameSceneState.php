<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * Фазы игровой сцены: `draft → preparing → active → finished`.
 */
final class GameSceneState
{
    /**
     * Разрешённые переходы. `finished` — терминальная фаза.
     */
    private const TRANSITIONS = [
        'draft' => ['preparing'],
        'preparing' => ['draft', 'active'],
        'active' => ['finished'],
        'finished' => [],
    ];

    /**
     * Создаёт сервис.
     *
     * @param GameSceneAccess $access Права сцены.
     * @param GameSceneRepository $scenes Сцены.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameSceneRepository $scenes,
    ) {
    }

    /**
     * Меняет фазу сцены и поднимает `state_version`.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param string $phase Новая фаза.
     *
     * @return GameSceneRecord Сцена после записи.
     *
     * @throws GameInvalidException Если фаза или переход недопустимы.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function setPhase(
        RequestActor $actor,
        int $sceneId,
        int $expectedStateVersion,
        string $phase,
    ): GameSceneRecord {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        $this->assertTransition($scene->getStatus(), $phase);

        return $this->scenes->advanceState($sceneId, $expectedStateVersion, ['status' => $phase]);
    }

    /**
     * Переводит сцену в `active` для старта боя.
     *
     * Бой привязывается только к `preparing`/`active`; `draft` ещё не имеет
     * позиций, `finished` уже закрыт. Уже активную сцену не трогаем.
     *
     * @param int $sceneId Сцена.
     *
     * @return GameSceneRecord Сцена после записи.
     *
     * @throws GameInvalidException Если сцена не готова к бою.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function activate(int $sceneId): GameSceneRecord
    {
        $scene = $this->scenes->getById($sceneId);
        if ($scene->getStatus() === 'active') {
            return $scene;
        }

        $this->assertTransition($scene->getStatus(), 'active');

        return $this->scenes->advanceState($sceneId, $scene->getStateVersion(), ['status' => 'active']);
    }

    /**
     * Проверяет переход между фазами.
     *
     * @param string $current Текущая фаза.
     * @param string $next Новая фаза.
     *
     * @return void
     *
     * @throws GameInvalidException Если переход недопустим.
     */
    private function assertTransition(string $current, string $next): void
    {
        if (in_array($next, self::TRANSITIONS[$current] ?? [], true)) {
            return;
        }

        throw new GameInvalidException('Game scene phase transition is not allowed');
    }
}
