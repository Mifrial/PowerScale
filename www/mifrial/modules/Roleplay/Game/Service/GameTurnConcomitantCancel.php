<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameBattleConflictException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;

/**
 * Отмена живого сопутствующего действия участника боя.
 */
final class GameTurnConcomitantCancel
{
    private readonly GameBattleLookup $lookup;

    /**
     * Создаёт сценарий.
     *
     * @param GameTurnAccess $access Права и сессия.
     * @param GameBattleRepository $battles Строки боя.
     * @param GameConcomitantActions $concomitant Сопутствующие действия.
     *
     * @return void
     */
    public function __construct(
        private readonly GameTurnAccess $access,
        private readonly GameBattleRepository $battles,
        private readonly GameConcomitantActions $concomitant,
    ) {
        $this->lookup = new GameBattleLookup($battles);
    }

    /**
     * Снимает попутчика указанного актора.
     *
     * @param GameRecord $game Игра.
     * @param int $sessionId Сессия.
     * @param int $actorUserId Пользователь.
     * @param bool $editAll Право править чужое.
     * @param array<string, mixed> $body Тело команды.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameInvalidException Если поля или актор битые.
     * @throws GameNotFoundException Если боя нет.
     * @throws GameBattleConflictException Если версия боя другая.
     */
    public function cancel(
        GameRecord $game,
        int $sessionId,
        int $actorUserId,
        bool $editAll,
        array $body,
    ): array {
        $battleId = $body['battleId'] ?? null;
        $expectedBattle = $body['expectedBattleVersion'] ?? null;
        $actionCode = $body['actionCode'] ?? null;
        $actor = $body['actor'] ?? null;
        if (
            !is_int($battleId)
            || !is_int($expectedBattle)
            || !is_string($actionCode)
            || $actionCode === ''
            || !is_array($actor)
        ) {
            throw new GameInvalidException('Game concomitant field is invalid');
        }

        $type = $actor['type'] ?? null;
        $id = $actor['id'] ?? null;
        if (($type !== 'character' && $type !== 'npc') || !is_int($id) || $id < 1) {
            throw new GameInvalidException('Game concomitant actor is invalid');
        }

        $battle = $this->lookup->find($battleId, $sessionId);
        if ($battle->getStateVersion() !== $expectedBattle) {
            throw new GameBattleConflictException($battle->getStateVersion());
        }

        $this->access->assertActor($game, $actorUserId, $editAll, ['type' => $type, 'id' => $id]);
        $this->concomitant->cancel($battle, $type, $id, $actionCode);

        return [
            'battleId' => $battleId,
            'version' => $battle->getStateVersion(),
            'cancelled' => true,
        ];
    }
}
