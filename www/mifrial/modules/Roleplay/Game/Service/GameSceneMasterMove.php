<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies
// Намеренный перенос ведущего: фигура, процесс, скорость, журнал и чат.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneChange;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameProcessRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;

/**
 * Перенос фигуры ведущим вне правил в проверяемой сцене.
 *
 * Не проверяет маршрут, препятствия, другие фигуры и ОД: только поле и его
 * границы. Закрывает открытый процесс фигуры, снимает её скорость и пишет
 * строку в чат игры.
 */
final class GameSceneMasterMove
{
    /**
     * Создаёт перенос.
     *
     * @param GameSceneAccess $access Права сцены.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameScenePlacement $placement Поле и границы.
     * @param GameProcessRepository $processes Открытые процессы.
     * @param GameBattleRepository $battles Бои сцены.
     * @param GameSessionRepository $sessions Сессии игры.
     * @param GameMovementState $movement Скорости боя.
     * @param GameSceneMutator $mutator Журнал изменений.
     * @param GameScenePieceOwners $owners Владельцы строк персонажей.
     * @param GameManualSheetChat $chat Строка в чат игры.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GamePieceRepository $pieces,
        private readonly GameScenePlacement $placement,
        private readonly GameProcessRepository $processes,
        private readonly GameBattleRepository $battles,
        private readonly GameSessionRepository $sessions,
        private readonly GameMovementState $movement,
        private readonly GameSceneMutator $mutator,
        private readonly GameScenePieceOwners $owners,
        private readonly GameManualSheetChat $chat,
    ) {
    }

    // phpcs:enable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies

    /**
     * Переносит фигуру без проверки правил движения.
     *
     * @param RequestActor $actor Ведущий.
     * @param int $pieceId Фигура.
     * @param int $expectedPieceVersion Версия фигуры у клиента.
     * @param int $boardId Поле.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param int|null $facing Поворот или null — сохранить прежний.
     * @param int|null $surfaceLevel Уровень поверхности или null — сохранить прежний.
     * @param string|null $comment Комментарий ведущего.
     *
     * @return GamePieceRecord Фигура после записи.
     *
     * @throws GameInvalidException Если сцена не проверяемая или точка вне поля.
     */
    public function move(
        RequestActor $actor,
        int $pieceId,
        int $expectedPieceVersion,
        int $boardId,
        int $x,
        int $y,
        ?int $facing = null,
        ?int $surfaceLevel = null,
        ?string $comment = null,
    ): GamePieceRecord {
        $piece = $this->pieces->getById($pieceId);
        $scene = $this->access->requireSceneForEdit($actor, $piece->getSceneId());
        if ($scene->getBattlegroundPolicy() !== GameScenePolicy::ASSISTED || $scene->getStatus() !== 'active') {
            throw new GameInvalidException('Game scene master move is available in assisted active scene only');
        }

        $game = $this->access->requireGameForWrite($actor, $scene->getGameId());
        $this->placement->assertOnBoard($scene, $piece, $boardId, $x, $y);
        $level = $surfaceLevel ?? $piece->getSurfaceLevel();
        $updated = $this->pieces->updateVersioned($pieceId, $expectedPieceVersion, [
            'board_id' => $boardId,
            'x' => $x,
            'y' => $y,
            'surface_level' => $level,
            'facing' => $facing ?? $piece->getFacing(),
            'is_placed' => true,
        ]);

        $battle = $this->closeProcesses($scene, $piece);
        $this->clearSpeed($battle, $piece);
        $this->announce($scene, $updated);
        $this->say($game, $actor, $piece, $x, $y, $comment);

        return $updated;
    }

    /**
     * Закрывает открытые процессы фигуры.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     *
     * @return GameBattleRecord|null Бой сцены.
     */
    private function closeProcesses(GameSceneRecord $scene, GamePieceRecord $piece): ?GameBattleRecord
    {
        $actorKind = $piece->getActorKind();
        $actorId = $piece->getActorId();
        if ($actorKind === null || $actorId === null) {
            return $this->battles->findByScene($scene->getId());
        }

        $battle = $this->battles->findByScene($scene->getId());
        if ($battle !== null) {
            $process = $this->processes->findOpenForActor($battle->getId(), $actorKind, $actorId);
            if ($process !== null) {
                $this->processes->updateState($process->getId(), ['status' => 'cancelled']);
            }
        }

        $sessionId = $this->sessions->findSessionId($scene->getGameId());
        if ($sessionId !== null) {
            foreach ($this->processes->findOpenForSession($sessionId) as $process) {
                if (
                    $process->getParticipantType() === $actorKind
                    && $process->getParticipantId() === $actorId
                ) {
                    $this->processes->updateState($process->getId(), ['status' => 'cancelled']);
                }
            }
        }

        return $battle;
    }

    /**
     * Снимает скорость фигуры в бою.
     *
     * @param GameBattleRecord|null $battle Бой.
     * @param GamePieceRecord $piece Фигура.
     *
     * @return void
     */
    private function clearSpeed(?GameBattleRecord $battle, GamePieceRecord $piece): void
    {
        $actorKind = $piece->getActorKind();
        $actorId = $piece->getActorId();
        if ($battle === null || $actorKind === null || $actorId === null) {
            return;
        }

        $this->movement->clearActor($battle->getId(), $actorKind . ':' . $actorId);
    }

    /**
     * Пишет изменение фигуры в журнал сцены.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура после записи.
     *
     * @return void
     */
    private function announce(GameSceneRecord $scene, GamePieceRecord $piece): void
    {
        $this->mutator->announce(
            $scene->getGameId(),
            null,
            null,
            [
                'sceneId' => $scene->getId(),
                'pieces' => [$piece->getId()],
                'masterMove' => true,
            ],
            GameSceneChange::create(
                $scene,
                [$piece],
                ownerUserIds: $this->owners->map($scene->getGameId(), [$piece]),
            ),
        );
    }

    /**
     * Строка чата о переносе.
     *
     * @param GameRecord $game Игра.
     * @param RequestActor $actor Ведущий.
     * @param GamePieceRecord $piece Фигура.
     * @param int $x Координата.
     * @param int $y Координата.
     * @param string|null $comment Комментарий ведущего.
     *
     * @return void
     */
    private function say(
        GameRecord $game,
        RequestActor $actor,
        GamePieceRecord $piece,
        int $x,
        int $y,
        ?string $comment,
    ): void {
        if ($game->getGameChatId() === null) {
            return;
        }

        $text = 'Ведущий перенёс фигуру «' . $piece->getLabel() . '» в точку ' . $x . ':' . $y . '.';
        $note = trim((string) $comment);
        if ($note !== '') {
            $text .= ' Комментарий: ' . $note;
        }

        $this->chat->say($game, $actor->getUserId(), $text);
    }
}
