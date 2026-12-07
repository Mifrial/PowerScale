<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Roleplay\Game\Dto\GameSceneChange;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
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
        // Завершённая сцена перезапускается в расстановку без отката позиций.
        'finished' => ['preparing'],
    ];

    /**
     * Фазы, которые могут быть текущими.
     */
    private const CURRENT_PHASES = ['preparing', 'active'];

    /**
     * Создаёт сервис.
     *
     * @param GameSceneAccess $access Права сцены.
     * @param GameSceneRepository $scenes Сцены.
     * @param GameSceneMutator $mutator Журнал изменений.
     * @param ITransactionRunner $transactionRunner Единица работы.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameSceneRepository $scenes,
        private readonly GameSceneMutator $mutator,
        private readonly ITransactionRunner $transactionRunner,
    ) {
    }

    /**
     * Меняет фазу сцены и поднимает `state_version`.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param string $phase Новая фаза.
     * @param string|null $idempotencyKey Ключ клиента или null.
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
        ?string $idempotencyKey = null,
    ): GameSceneRecord {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        $this->assertTransition($scene->getStatus(), $phase);

        $updated = $this->scenes->advanceState($sceneId, $expectedStateVersion, ['status' => $phase]);
        $this->announce($updated, $idempotencyKey);

        return $updated;
    }

    /**
     * Меняет настройки сетки сцены и поднимает `state_version`.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param bool $showGrid Показывать сетку.
     * @param bool $snapToGrid Привязка фигур к сетке.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return GameSceneRecord Сцена после записи.
     *
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function setGridOptions(
        RequestActor $actor,
        int $sceneId,
        int $expectedStateVersion,
        bool $showGrid,
        bool $snapToGrid,
        ?string $idempotencyKey = null,
    ): GameSceneRecord {
        $this->access->requireSceneForEdit($actor, $sceneId);
        $updated = $this->scenes->advanceState($sceneId, $expectedStateVersion, [
            'show_grid' => $showGrid,
            'snap_to_grid' => $snapToGrid,
        ]);
        // Флаги живут в геометрии ответа: заставляем подписчиков перечитать её.
        $this->mutator->announce(
            $updated->getGameId(),
            null,
            $idempotencyKey,
            ['sceneId' => $updated->getId(), 'gridOptions' => true],
            GameSceneChange::create($updated, [], [], [], geometry: true),
        );

        return $updated;
    }

    /**
     * Переводит сцену в `active` для старта боя.
     *
     * Бой привязывается только к `preparing`/`active`; `draft` ещё не имеет
     * позиций, `finished` уже закрыт. Уже активную сцену не трогаем.
     *
     * @param int $sceneId Сцена.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return GameSceneRecord Сцена после записи.
     *
     * @throws GameInvalidException Если сцена не готова к бою.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function activate(int $sceneId, ?string $idempotencyKey = null): GameSceneRecord
    {
        $scene = $this->scenes->getById($sceneId);
        if ($scene->getStatus() === 'active') {
            return $scene;
        }

        $this->assertTransition($scene->getStatus(), 'active');

        $updated = $this->scenes->advanceState($sceneId, $scene->getStateVersion(), ['status' => 'active']);
        $this->announce($updated, $idempotencyKey);

        return $updated;
    }

    /**
     * Завершает активную сцену.
     *
     * Конец боя и остановка сессии гасят связанную сцену без актора: право
     * уже проверил боевой сценарий. Уже завершённую сцену повторно не пишем,
     * `draft` и `preparing` не трогаем — их закрывает ведущий вручную.
     *
     * @param int $sceneId Сцена.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return GameSceneRecord|null Сцена после записи или null, если завершать нечего.
     *
     * @throws GameNotFoundException Если сцены нет.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function finish(int $sceneId, ?string $idempotencyKey = null): ?GameSceneRecord
    {
        $scene = $this->scenes->getById($sceneId);
        if ($scene->getStatus() === 'finished') {
            return $scene;
        }

        if ($scene->getStatus() !== 'active') {
            return null;
        }

        $updated = $this->scenes->advanceState($sceneId, $scene->getStateVersion(), ['status' => 'finished']);
        $this->announce($updated, $idempotencyKey);

        return $updated;
    }

    /**
     * Делает сцену текущей, не меняя версии.
     *
     * Текущей может быть только сцена в `preparing`/`active`: `draft` ещё
     * редактируется, `finished` уже закрыта.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return GameSceneRecord Сцена после записи.
     *
     * @throws GameInvalidException Если фаза не допускает текущесть.
     */
    public function setCurrent(
        RequestActor $actor,
        int $sceneId,
        ?string $idempotencyKey = null,
    ): GameSceneRecord {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        if (!in_array($scene->getStatus(), self::CURRENT_PHASES, true)) {
            throw new GameInvalidException('Game scene phase cannot be current');
        }

        if ($scene->isCurrent()) {
            return $scene;
        }

        $updated = $this->transactionRunner->run(function () use ($scene): GameSceneRecord {
            $this->scenes->clearCurrent($scene->getGameId());
            $this->scenes->markCurrent($scene->getId());

            return $this->scenes->getById($scene->getId());
        });
        $this->mutator->announce(
            $updated->getGameId(),
            null,
            $idempotencyKey,
            ['sceneId' => $updated->getId(), 'current' => true],
            GameSceneChange::create($updated, [], [], [], current: true),
        );

        return $updated;
    }

    /**
     * Пишет смену фазы в журнал сцены.
     *
     * @param GameSceneRecord $scene Сцена после записи.
     * @param string|null $idempotencyKey Ключ клиента или null.
     *
     * @return void
     */
    private function announce(GameSceneRecord $scene, ?string $idempotencyKey): void
    {
        $this->mutator->announce(
            $scene->getGameId(),
            null,
            $idempotencyKey,
            ['sceneId' => $scene->getId(), 'phase' => $scene->getStatus()],
            GameSceneChange::create($scene, [], [], [], phaseChanged: true),
        );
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
