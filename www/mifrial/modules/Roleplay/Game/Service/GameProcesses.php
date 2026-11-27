<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameProcessRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGameProcesses;
use Mifrial\Roleplay\Game\Interface\Service\IGames;
use Mifrial\Roleplay\Game\Interface\Service\IGameSessionRoster;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameProcessRepository;
use Mifrial\Roleplay\Game\Repository\GameSessionRepository;

/**
 * Открытие и resolve process. Эффект листа не считает.
 */
final class GameProcesses implements IGameProcesses
{
    /**
     * Создаёт сценарий.
     *
     * @param IGames $games Игра.
     * @param GameSessionRepository $sessions Сессия.
     * @param IGameSessionRoster $sessionRoster Снимок.
     * @param GameNpcRepository $npcs NPC.
     * @param GameBattleRepository $battles Бой.
     * @param GameProcessRepository $processes Строки.
     * @param GameProcessCleanup $cleanup Снятие состояний при закрытии.
     *
     * @return void
     */
    public function __construct(
        private readonly IGames $games,
        private readonly GameSessionRepository $sessions,
        private readonly IGameSessionRoster $sessionRoster,
        private readonly GameNpcRepository $npcs,
        private readonly GameBattleRepository $battles,
        private readonly GameProcessRepository $processes,
        private readonly GameProcessCleanup $cleanup,
    ) {
    }

    /**
     * Пишет open.
     *
     * @param int $gameId Игра.
     * @param int|null $battleId Бой или null.
     * @param string $participantType Тип character или npc.
     * @param int $participantId Участник.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws GameInvalidException Если сессии нет, игра completed или участник пустой.
     * @throws GameNotFoundException Если игры, снимка, NPC или боя нет.
     */
    public function open(int $gameId, ?int $battleId, string $participantType, int $participantId): array
    {
        $this->assertParticipant($participantType, $participantId);
        $sessionId = $this->requireSession($gameId);
        if ($battleId === null) {
            $this->assertSessionMember($gameId, $participantType, $participantId);
        } else {
            $this->assertBattleMember($sessionId, $battleId, $participantType, $participantId);
        }

        return $this->view($this->processes->add($sessionId, $battleId, $participantType, $participantId));
    }

    /**
     * Переводит open в resolved.
     *
     * @param int $processId Process.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если статус не open.
     */
    public function resolve(int $processId): array
    {
        $row = $this->processes->getById($processId);
        if ($row->getStatus() !== 'open') {
            throw new GameInvalidException('Game process is not open');
        }

        $this->cleanRow($row);
        $this->processes->updateState($processId, ['status' => 'resolved']);

        return $this->view($this->processes->getById($processId));
    }

    /**
     * Переводит одну строку open в cancelled.
     *
     * @param int $processId Process.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws GameNotFoundException Если строки нет.
     * @throws GameInvalidException Если статус не open.
     */
    public function cancel(int $processId): array
    {
        $row = $this->processes->getById($processId);
        if ($row->getStatus() !== 'open') {
            throw new GameInvalidException('Game process is not open');
        }

        $this->cleanRow($row);
        $this->processes->updateState($processId, ['status' => 'cancelled']);

        return $this->view($this->processes->getById($processId));
    }

    /**
     * Гасит open персонажа текущей сессии.
     *
     * @param int $gameId Игра.
     * @param int $characterId Персонаж.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строку сняли.
     * @throws GameInvalidException Если поле.
     */
    public function cancelOpenForCharacter(int $gameId, int $characterId): void
    {
        $sessionId = $this->sessions->findSessionId($gameId);
        if ($sessionId === null) {
            return;
        }

        $this->cancelRows(
            $this->game($gameId),
            $this->processes->findOpenForCharacter($sessionId, $characterId),
        );
    }

    /**
     * Гасит open одного боя.
     *
     * @param int $battleId Бой.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строку сняли.
     * @throws GameInvalidException Если поле.
     */
    public function cancelOpenForBattle(int $battleId): void
    {
        $rows = $this->processes->findOpenForBattle($battleId);
        if ($rows === []) {
            return;
        }

        $sessionId = $this->battles->find($battleId)?->getSessionId() ?? $rows[0]->getSessionId();
        $this->cancelRows($this->gameOfSession($sessionId), $rows);
    }

    /**
     * Гасит оставшиеся open сессии.
     *
     * @param int $sessionId Сессия.
     *
     * @return void
     *
     * @throws GameNotFoundException Если строку сняли.
     * @throws GameInvalidException Если поле.
     */
    public function cancelOpenForSession(int $sessionId): void
    {
        $this->cancelRows(
            $this->gameOfSession($sessionId),
            $this->processes->findOpenForSession($sessionId),
        );
    }

    /**
     * Снимает состояния и гасит строки.
     *
     * @param GameRecord|null $game Игра или null, если сессии уже нет.
     * @param array<int, GameProcessRecord> $rows Строки.
     *
     * @return void
     *
     * @throws GameInvalidException Если карточка процесса битая.
     * @throws GameNotFoundException Если строку сняли.
     * @throws \Mifrial\Roleplay\Character\Exception\CharacterConflictException Если версия не сошлась.
     * @throws \Mifrial\Roleplay\Game\Exception\GameEconomyConflictException Если версия не сошлась.
     */
    private function cancelRows(?GameRecord $game, array $rows): void
    {
        foreach ($rows as $row) {
            if ($game !== null) {
                $this->cleanup->clean($game, $row);
            }

            $this->processes->updateState($row->getId(), ['status' => 'cancelled']);
        }
    }

    /**
     * Снимает состояния одной закрываемой строки.
     *
     * @param GameProcessRecord $row Строка.
     *
     * @return void
     *
     * @throws GameInvalidException Если карточка процесса битая.
     * @throws GameNotFoundException Если игры нет.
     * @throws \Mifrial\Roleplay\Character\Exception\CharacterConflictException Если версия не сошлась.
     * @throws \Mifrial\Roleplay\Game\Exception\GameEconomyConflictException Если версия не сошлась.
     */
    private function cleanRow(GameProcessRecord $row): void
    {
        $game = $this->gameOfSession($row->getSessionId());
        if ($game !== null) {
            $this->cleanup->clean($game, $row);
        }
    }

    /**
     * Игра по сессии.
     *
     * @param int $sessionId Сессия.
     *
     * @return GameRecord|null Игра или null.
     *
     * @throws GameNotFoundException Если игры нет.
     */
    private function gameOfSession(int $sessionId): ?GameRecord
    {
        $gameId = $this->sessions->findGameId($sessionId);
        if ($gameId === null) {
            return null;
        }

        return $this->game($gameId);
    }

    /**
     * Живая игра.
     *
     * @param int $gameId Игра.
     *
     * @return GameRecord Игра.
     *
     * @throws GameNotFoundException Если игры нет.
     */
    private function game(int $gameId): GameRecord
    {
        return $this->games->get($gameId);
    }

    /**
     * Тип и id участника.
     *
     * @param string $participantType Тип.
     * @param int $participantId Id.
     *
     * @return void
     *
     * @throws GameInvalidException Если тип чужой или id меньше 1.
     */
    private function assertParticipant(string $participantType, int $participantId): void
    {
        if (($participantType !== 'character' && $participantType !== 'npc') || $participantId < 1) {
            throw new GameInvalidException('Game process participant is invalid');
        }
    }

    /**
     * Живая сессия незакрытой игры.
     *
     * @param int $gameId Игра.
     *
     * @return int Id сессии.
     *
     * @throws GameNotFoundException Если игры нет.
     * @throws GameInvalidException Если completed или сессии нет.
     */
    private function requireSession(int $gameId): int
    {
        if ($this->games->get($gameId)->isCompleted()) {
            throw new GameInvalidException('Completed game is read-only');
        }

        $sessionId = $this->sessions->findSessionId($gameId);
        if ($sessionId === null) {
            throw new GameInvalidException('Game session is not running');
        }

        return $sessionId;
    }

    /**
     * Персонаж снимка или NPC этой игры.
     *
     * @param int $gameId Игра.
     * @param string $participantType Тип.
     * @param int $participantId Id.
     *
     * @return void
     *
     * @throws GameNotFoundException Если участника нет.
     */
    private function assertSessionMember(int $gameId, string $participantType, int $participantId): void
    {
        $inSession = $this->sessionRoster->isParticipant($gameId, $participantId);
        if ($participantType === 'character' && !$inSession) {
            throw new GameNotFoundException('Game character was not found');
        }

        if ($participantType === 'npc' && $this->npcs->getById($participantId)->getGameId() !== $gameId) {
            throw new GameNotFoundException('Game NPC was not found');
        }
    }

    /**
     * Участник открытого боя этой сессии.
     *
     * @param int $sessionId Сессия.
     * @param int $battleId Бой.
     * @param string $participantType Тип.
     * @param int $participantId Id.
     *
     * @return void
     *
     * @throws GameNotFoundException Если боя или участника нет.
     * @throws GameInvalidException Если состав битый.
     */
    private function assertBattleMember(
        int $sessionId,
        int $battleId,
        string $participantType,
        int $participantId,
    ): void {
        $battle = $this->battles->find($battleId);
        if ($battle === null || $battle->getSessionId() !== $sessionId) {
            throw new GameNotFoundException('Game battle was not found');
        }

        foreach ($this->battles->participants->find($battleId) as $participant) {
            if ($participant['type'] === $participantType && $participant['id'] === $participantId) {
                return;
            }
        }

        throw new GameNotFoundException('Game battle participant was not found');
    }

    /**
     * Вид строки.
     *
     * @param GameProcessRecord $row Строка.
     *
     * @return array<string, mixed> Поля.
     */
    private function view(GameProcessRecord $row): array
    {
        return [
            'processId' => $row->getId(),
            'sessionId' => $row->getSessionId(),
            'battleId' => $row->getBattleId(),
            'participantType' => $row->getParticipantType(),
            'participantId' => $row->getParticipantId(),
            'status' => $row->getStatus(),
        ];
    }
}
