<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Interface\Service\IGameProcesses;
use Mifrial\Roleplay\Game\Repository\GameActionRepository;
use Mifrial\Roleplay\Game\Repository\GameActiveEffectRepository;
use Mifrial\Roleplay\Game\Repository\GameActiveSpellRepository;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GameCheckRepository;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;

/**
 * Завершает сцены, снимает бои сессии и затем саму сессию одной транзакцией.
 */
final class GameBattleCleanup
{
    /**
     * Создаёт снятие.
     *
     * @param ISmartTableGateway $smartTableGateway Шлюз.
     * @param GameSessionRepository $sessionRepository Строка сессии.
     * @param IGameProcesses $processes Процессы сессии.
     * @param GameSceneState $sceneState Фазы сцен.
     *
     * @return void
     */
    public function __construct(
        private readonly ISmartTableGateway $smartTableGateway,
        private readonly GameSessionRepository $sessionRepository,
        private readonly IGameProcesses $processes,
        private readonly GameSceneState $sceneState,
    ) {
    }

    /**
     * Удаляет бои, команды и сессию.
     *
     * @param int $sessionId Сессия.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строку уже сняли.
     * @throws GameInvalidException Если поле.
     */
    public function deleteWithSession(int $sessionId): void
    {
        $this->smartTableGateway->transaction(function () use ($sessionId): void {
            $this->processes->cancelOpenForSession($sessionId);
            (new GameCheckRepository($this->smartTableGateway))->deleteBySession($sessionId);
            (new GameActionRepository($this->smartTableGateway))->deleteBySession($sessionId);
            $battles = new GameBattleRepository($this->smartTableGateway);
            $battleIds = $battles->findIdsBySession($sessionId);
            // Фаза сцены пишет свою команду: её снимаем тем же deleteBySession.
            $this->finishScenes($battles, $battleIds);
            (new GameCommandRepository($this->smartTableGateway))->deleteBySession($sessionId);
            $this->deleteBattles($battles, $battleIds);
            $this->sessionRepository->deleteSession($sessionId);
        });
    }

    /**
     * Завершает сцены боёв сессии.
     *
     * @param GameBattleRepository $battles Бои.
     * @param list<int> $battleIds Id боёв.
     *
     * @return void
     *
     * @throws GameNotFoundException Если сцены нет.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    private function finishScenes(GameBattleRepository $battles, array $battleIds): void
    {
        foreach ($battleIds as $battleId) {
            $battle = $battles->find($battleId);
            if ($battle !== null && $battle->getSceneId() !== null) {
                $this->sceneState->finish($battle->getSceneId());
            }
        }
    }

    /**
     * Снимает заклинания, эффекты и строки боёв сессии.
     *
     * @param GameBattleRepository $battles Бои.
     * @param list<int> $battleIds Id боёв.
     *
     * @return void
     */
    private function deleteBattles(GameBattleRepository $battles, array $battleIds): void
    {
        $activeSpells = new GameActiveSpellRepository($this->smartTableGateway);
        $activeEffects = new GameActiveEffectRepository($this->smartTableGateway);
        foreach ($battleIds as $battleId) {
            $activeSpells->deleteForBattle($battleId);
            $activeEffects->deleteForBattle($battleId);
            $battles->delete($battleId);
        }
    }
}
