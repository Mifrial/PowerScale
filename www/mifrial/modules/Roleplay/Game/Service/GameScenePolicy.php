<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Политика сцены: права, фигуры, процессы и журнал — разные порты.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneChange;
use Mifrial\Roleplay\Game\Dto\GameScenePolicyConflict;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameScenePolicyConflictException;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameProcessRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;

/**
 * Смена политики сцены: свободная или проверяемая.
 *
 * В `assisted` каждая размещённая фигура проверяется для движения, а сцена
 * с открытым процессом не переключается: движение сначала нужно завершить.
 */
final class GameScenePolicy
{
    public const FREEFORM = 'freeform';

    public const ASSISTED = 'assisted';

    /**
     * Допустимые политики.
     */
    private const POLICIES = [self::FREEFORM, self::ASSISTED];

    /**
     * Фазы, в которых политику можно менять.
     */
    private const EDITABLE_PHASES = ['draft', 'preparing', 'active'];

    /**
     * Создаёт сервис.
     *
     * @param GameSceneAccess $access Права сцены.
     * @param GameSceneRepository $scenes Сцены.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameScenePlacement $placement Проверка точки.
     * @param GameSceneMutator $mutator Журнал изменений.
     * @param GameBattleRepository $battles Бои сцены.
     * @param GameProcessRepository $processes Открытые процессы.
     * @param GameSessionRepository $sessions Сессии игры.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameSceneRepository $scenes,
        private readonly GamePieceRepository $pieces,
        private readonly GameScenePlacement $placement,
        private readonly GameSceneMutator $mutator,
        private readonly GameBattleRepository $battles,
        private readonly GameProcessRepository $processes,
        private readonly GameSessionRepository $sessions,
    ) {
    }

    // phpcs:enable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

    /**
     * Меняет политику сцены с CAS по версии состояния.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param string $policy Новая политика.
     *
     * @return GameSceneRecord Сцена после записи.
     *
     * @throws GameInvalidException Если политика, фаза или процессы недопустимы.
     * @throws GameScenePolicyConflictException Если фигуры мешают движению.
     */
    public function set(
        RequestActor $actor,
        int $sceneId,
        int $expectedStateVersion,
        string $policy,
    ): GameSceneRecord {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        if (!in_array($policy, self::POLICIES, true)) {
            throw new GameInvalidException('Game scene policy is not supported');
        }

        if (!in_array($scene->getStatus(), self::EDITABLE_PHASES, true)) {
            throw new GameInvalidException('Game scene policy cannot be changed in this phase');
        }

        if ($policy === self::ASSISTED) {
            $this->assertNoOpenProcess($scene);
            $conflicts = $this->conflicts($scene);
            if ($conflicts !== []) {
                throw new GameScenePolicyConflictException(
                    array_map(
                        static fn (GameScenePolicyConflict $conflict): array => $conflict->toArray(),
                        $conflicts,
                    ),
                );
            }
        }

        $fields = ['battleground_policy' => $policy];
        $fogDisabled = $policy === self::FREEFORM && $scene->isFogEnabled();
        if ($fogDisabled) {
            $fields['fog_enabled'] = false;
        }

        $sceneAfter = $this->scenes->advanceState($sceneId, $expectedStateVersion, $fields);
        $this->announce($sceneAfter, $policy, $fogDisabled);

        return $sceneAfter;
    }

    /**
     * Конфликты размещённых фигур для движения.
     *
     * @param GameSceneRecord $scene Сцена.
     *
     * @return array<int, GameScenePolicyConflict> Конфликты.
     */
    public function conflicts(GameSceneRecord $scene): array
    {
        $conflicts = [];
        foreach ($this->pieces->findByScene($scene->getId()) as $piece) {
            $conflict = $this->pieceConflict($scene, $piece);
            if ($conflict !== null) {
                $conflicts[] = $conflict;
            }
        }

        return $conflicts;
    }

    /**
     * Конфликт одной размещённой фигуры.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     *
     * @return GameScenePolicyConflict|null Конфликт или null.
     */
    private function pieceConflict(GameSceneRecord $scene, GamePieceRecord $piece): ?GameScenePolicyConflict
    {
        $boardId = $piece->getBoardId();
        $x = $piece->getX();
        $y = $piece->getY();
        if (!$piece->isPlaced() || $boardId === null || $x === null || $y === null) {
            return null;
        }

        $code = $this->placement->conflict(
            $scene,
            $piece,
            $boardId,
            $x,
            $y,
            $piece->getSurfaceLevel(),
            true,
            true,
        );
        if ($code === null) {
            return null;
        }

        return new GameScenePolicyConflict($piece->getId(), $piece->getLabel(), $code, $x, $y);
    }

    /**
     * Отказ, если у фигуры сцены открыт процесс.
     *
     * @param GameSceneRecord $scene Сцена.
     *
     * @return void
     *
     * @throws GameInvalidException Если процесс открыт.
     */
    private function assertNoOpenProcess(GameSceneRecord $scene): void
    {
        $open = [];
        $battle = $this->battles->findByScene($scene->getId());
        if ($battle !== null) {
            foreach ($this->processes->findOpenForBattle($battle->getId()) as $process) {
                $open[$process->getParticipantType() . ':' . $process->getParticipantId()] = true;
            }
        }

        $sessionId = $this->sessions->findSessionId($scene->getGameId());
        if ($sessionId !== null) {
            foreach ($this->processes->findOpenForSession($sessionId) as $process) {
                $open[$process->getParticipantType() . ':' . $process->getParticipantId()] = true;
            }
        }

        if ($open === []) {
            return;
        }

        foreach ($this->pieces->findByScene($scene->getId()) as $piece) {
            $actorKind = $piece->getActorKind();
            $actorId = $piece->getActorId();
            if ($actorKind !== null && $actorId !== null && isset($open[$actorKind . ':' . $actorId])) {
                throw new GameInvalidException('Game scene piece process is still open');
            }
        }
    }

    /**
     * Объявляет смену политики в SSE.
     *
     * @param GameSceneRecord $scene Сцена после записи.
     * @param string $policy Новая политика.
     * @param bool $fogDisabled Туман выключен вместе с политикой.
     *
     * @return void
     */
    private function announce(GameSceneRecord $scene, string $policy, bool $fogDisabled = false): void
    {
        $this->mutator->announce(
            $scene->getGameId(),
            null,
            null,
            [
                'sceneId' => $scene->getId(),
                'policy' => $policy,
            ],
            GameSceneChange::create($scene, policy: true, fog: $fogDisabled),
        );
    }
}
