<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;

/**
 * Кто видит и кто двигает фигуру сцены.
 *
 * Ведущий видит и двигает любую фигуру. Игрок — свою строку
 * `game_character` в `preparing`/`active`; объектами управляют по
 * `control_mode`. Скрытую фигуру получают ведущий и владелец.
 */
final class GameScenePieceAccess
{
    private const PLAYER_PHASES = ['preparing', 'active'];

    /**
     * Создаёт проверки.
     *
     * @param GameSceneAccess $sceneAccess Права сцены.
     * @param GameCharacterRepository $characters Строки персонажей игры.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $sceneAccess,
        private readonly GameCharacterRepository $characters,
    ) {
    }

    /**
     * Строки персонажей, которыми владеет игрок.
     *
     * @param int $gameId Игра.
     * @param int $actorUserId Актор.
     *
     * @return array<int, true> Id строк → true.
     */
    public function ownedCharacterIds(int $gameId, int $actorUserId): array
    {
        $owned = [];
        foreach ($this->characters->getListByGame($gameId, $actorUserId) as $record) {
            if ($record->getStatus() === 'active') {
                $owned[$record->getId()] = true;
            }
        }

        return $owned;
    }

    /**
     * Ведущий ли актор для сцены.
     *
     * @param RequestActor $actor Актор.
     * @param GameSceneRecord $scene Сцена.
     *
     * @return bool Флаг.
     */
    public function isMaster(RequestActor $actor, GameSceneRecord $scene): bool
    {
        return $this->sceneAccess->canEdit($actor, $scene);
    }

    /**
     * Владелец ли актор фигуры без учёта ведущего.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param int $actorUserId Актор.
     * @param array<int, true> $ownedCharacters Строки персонажей игрока.
     *
     * @return bool Флаг.
     */
    public function isOwner(GamePieceRecord $piece, int $actorUserId, array $ownedCharacters): bool
    {
        if ($piece->getPieceKind() === 'character') {
            $actorId = $piece->getActorId();

            return $actorId !== null && isset($ownedCharacters[$actorId]);
        }

        return $piece->getControlMode() === 'users'
            && in_array($actorUserId, $piece->getControlUserIds(), true);
    }

    /**
     * Получает ли актор фигуру в снимке.
     *
     * @param RequestActor $actor Актор.
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param array<int, true> $ownedCharacters Строки персонажей игрока.
     *
     * @return bool Флаг.
     */
    public function canSee(
        RequestActor $actor,
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        array $ownedCharacters,
    ): bool {
        if ($this->isMaster($actor, $scene) || !$piece->isHidden()) {
            return true;
        }

        return $this->isOwner($piece, $actor->getUserId(), $ownedCharacters);
    }

    /**
     * Может ли актор двигать фигуру.
     *
     * @param RequestActor $actor Актор.
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param array<int, true> $ownedCharacters Строки персонажей игрока.
     *
     * @return bool Флаг.
     */
    public function canControl(
        RequestActor $actor,
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        array $ownedCharacters,
    ): bool {
        if ($this->isMaster($actor, $scene)) {
            return true;
        }

        if (!in_array($scene->getStatus(), self::PLAYER_PHASES, true)) {
            return false;
        }

        return $piece->getPieceKind() === 'character'
            ? $this->isOwner($piece, $actor->getUserId(), $ownedCharacters)
            : $this->canControlObject($piece, $actor->getUserId());
    }

    /**
     * Требует права двигать фигуру.
     *
     * @param RequestActor $actor Актор.
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param array<int, true> $ownedCharacters Строки персонажей игрока.
     *
     * @return void
     *
     * @throws ActionException AUTH_DENIED.
     */
    public function assertControl(
        RequestActor $actor,
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        array $ownedCharacters,
    ): void {
        if ($this->canControl($actor, $scene, $piece, $ownedCharacters)) {
            return;
        }

        throw new ActionException('AUTH_DENIED', 'Permission denied');
    }

    /**
     * Требует права скрывать и показывать фигуру.
     *
     * @param RequestActor $actor Актор.
     * @param GameSceneRecord $scene Сцена.
     * @param GamePieceRecord $piece Фигура.
     * @param array<int, true> $ownedCharacters Строки персонажей игрока.
     *
     * @return void
     *
     * @throws ActionException AUTH_DENIED.
     */
    public function assertVisibility(
        RequestActor $actor,
        GameSceneRecord $scene,
        GamePieceRecord $piece,
        array $ownedCharacters,
    ): void {
        if (
            $this->isMaster($actor, $scene)
            || $this->isOwner($piece, $actor->getUserId(), $ownedCharacters)
        ) {
            return;
        }

        throw new ActionException('AUTH_DENIED', 'Permission denied');
    }

    /**
     * Управление объектом или декором.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param int $actorUserId Актор.
     *
     * @return bool Флаг.
     */
    private function canControlObject(GamePieceRecord $piece, int $actorUserId): bool
    {
        return match ($piece->getControlMode()) {
            'anyone' => true,
            'users' => in_array($actorUserId, $piece->getControlUserIds(), true),
            default => false,
        };
    }
}
