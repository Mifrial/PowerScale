<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyConstructorDependencies,MifrialCodingStandard.Metrics.ClassQuality.ClassTooLong,MifrialCodingStandard.Metrics.ClassQuality.ClassComplexityTooHigh -- запись боя: старт, состав и конец делят CAS и транзакцию.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameBattleRecord;
use Mifrial\Roleplay\Game\Exception\GameBattleConflictException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Interface\Service\IGameProcesses;
use Mifrial\Roleplay\Game\Interface\Service\IGameSessionRoster;
use Mifrial\Roleplay\Game\Repository\GameActiveEffectRepository;
use Mifrial\Roleplay\Game\Repository\GameActiveSpellRepository;
use Mifrial\Roleplay\Game\Repository\GameBattleRepository;
use Mifrial\Roleplay\Game\Repository\GameCommandRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Запись боя внутри уже открытой транзакции.
 */
final class GameBattleMutator
{
    private readonly GameBattleLookup $lookup;

    /**
     * Создаёт запись.
     *
     * @param GameBattleRepository $battles Бои.
     * @param GameCommandRepository $commands Команды.
     * @param GameNpcRepository $npcs NPC.
     * @param IGameSessionRoster $sessionRoster Снимок сессии.
     * @param IGameProcesses $processes Process боя.
     * @param GameBattleOrder $order Порядок хода.
     * @param GameActiveSpellRepository $activeSpells Строки поддержания.
     * @param GameActiveEffectRepository $activeEffects Строки длительных эффектов.
     * @param GameBattleScene $scene Связь со сценой.
     *
     * @return void
     */
    public function __construct(
        private readonly GameBattleRepository $battles,
        private readonly GameCommandRepository $commands,
        private readonly GameNpcRepository $npcs,
        private readonly IGameSessionRoster $sessionRoster,
        private readonly IGameProcesses $processes,
        private readonly GameBattleOrder $order,
        private readonly GameActiveSpellRepository $activeSpells,
        private readonly GameActiveEffectRepository $activeEffects,
        private readonly GameBattleScene $scene,
    ) {
        $this->lookup = new GameBattleLookup($battles);
    }

    /**
     * Вставляет бой и состав.
     *
     * @param int $gameId Игра.
     * @param int $sessionId Сессия.
     * @param string $idempotencyKey Ключ.
     * @param list<array{type: string, id: int}> $participants Состав.
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     * @param array<mixed>|null $rolls Способы инициативы или null.
     * @param int|null $sceneId Сцена или null, если бой без сцены.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameNotFoundException Если участника нет.
     * @throws GameInvalidException Если поле или проверка.
     * @throws GameBattleConflictException Если ключ занят.
     */
    public function start(
        int $gameId,
        int $sessionId,
        string $idempotencyKey,
        array $participants,
        int $spaceId,
        int $rulesRevision,
        ?array $rolls = null,
        ?int $sceneId = null,
    ): array {
        $this->assertMembers($gameId, $participants);
        $battle = $this->openBattle($gameId, $sessionId, $participants, $sceneId);
        [$version, $order] = $this->startOrder($battle->getId(), $spaceId, $rulesRevision, $participants, $rolls);
        $result = $this->opened($battle->getId(), $version, $sceneId);
        if ($order !== null) {
            $result['order'] = $order;
        }

        $this->commands->add(
            $gameId,
            $sessionId,
            'battle',
            $idempotencyKey,
            $this->bodyOf($participants, $rolls, $sceneId),
            $result,
        );

        return $result;
    }

    /**
     * Меняет состав и версию.
     *
     * @param int $gameId Игра.
     * @param int $sessionId Сессия.
     * @param int $battleId Бой.
     * @param string $idempotencyKey Ключ.
     * @param list<array{type: string, id: int}> $participants Состав.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     * @param array<mixed>|null $rolls Способы инициативы новых участников или null.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameNotFoundException Если боя или участника нет.
     * @throws GameInvalidException Если поле или проверка новых.
     * @throws GameBattleConflictException Если версия или ключ.
     */
    public function setRoster(
        int $gameId,
        int $sessionId,
        int $battleId,
        string $idempotencyKey,
        array $participants,
        int $expectedVersion,
        int $spaceId,
        int $rulesRevision,
        ?array $rolls = null,
    ): array {
        $current = $this->lookup->find($battleId, $sessionId);
        $this->assertMembers($gameId, $participants);
        [$battle, $turnOrder] = $this->applyRoster(
            $gameId,
            $battleId,
            $current,
            $participants,
            $expectedVersion,
            $spaceId,
            $rulesRevision,
            $rolls,
        );
        $result = $this->rosterResult($battle, $turnOrder, $current->getSceneId());
        $this->recordRoster($gameId, $sessionId, $battleId, $idempotencyKey, $participants, $expectedVersion, $result);

        return $result;
    }

    /**
     * Снимает один бой.
     *
     * @param int $gameId Игра.
     * @param int $sessionId Сессия.
     * @param int $battleId Бой.
     * @param string $idempotencyKey Ключ.
     * @param int $expectedVersion Ожидаемая версия.
     *
     * @return array<string, mixed> Итог.
     *
     * @throws GameNotFoundException Если боя нет.
     * @throws GameBattleConflictException Если версия или ключ.
     * @throws GameInvalidException Если поле.
     */
    public function end(
        int $gameId,
        int $sessionId,
        int $battleId,
        string $idempotencyKey,
        int $expectedVersion,
    ): array {
        $battle = $this->lookup->find($battleId, $sessionId);
        if ($battle->getStateVersion() !== $expectedVersion) {
            throw new GameBattleConflictException($battle->getStateVersion());
        }

        $sceneId = $battle->getSceneId();
        $this->processes->cancelOpenForBattle($battleId);
        $this->activeSpells->deleteForBattle($battleId);
        $this->activeEffects->deleteForBattle($battleId);
        $this->battles->delete($battleId);
        if ($sceneId !== null) {
            $this->scene->finish($gameId, $sceneId);
        }

        $result = [
            'battleId' => $battleId,
            'ended' => true,
        ];
        $this->commands->add($gameId, $sessionId, 'battle', $idempotencyKey, [
            'battleId' => $battleId,
            'expectedVersion' => $expectedVersion,
        ], $result);

        return $result;
    }

    /**
     * Закрывает бой по завершении сцены.
     *
     * @param int $gameId Игра.
     * @param int $sceneId Сцена.
     *
     * @return void
     *
     * @throws GameBattleConflictException Если версия боя устарела.
     */
    public function endByScene(int $gameId, int $sceneId): void
    {
        $battle = $this->battles->findByScene($sceneId);
        if ($battle === null) {
            return;
        }

        $this->end(
            $gameId,
            $battle->getSessionId(),
            $battle->getId(),
            sprintf('scene-finish-%d-%d-%d', $sceneId, $battle->getId(), $battle->getStateVersion()),
            $battle->getStateVersion(),
        );
    }

    /**
     * Меняет состав, порядок и сцену внутри боя.
     *
     * @param int $gameId Игра.
     * @param int $battleId Бой.
     * @param GameBattleRecord $current Бой до записи.
     * @param list<array{type: string, id: int}> $participants Новый состав.
     * @param int $expectedVersion Ожидаемая версия.
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     * @param array<mixed>|null $rolls Способы инициативы новых участников или null.
     *
     * @return array{0: GameBattleRecord, 1: list<array<string, mixed>>|null} Бой и порядок.
     *
     * @throws GameInvalidException Если участник или сцена недопустимы.
     * @throws GameBattleConflictException Если версия другая.
     * @throws GameNotFoundException Если листа нет.
     */
    private function applyRoster(
        int $gameId,
        int $battleId,
        GameBattleRecord $current,
        array $participants,
        int $expectedVersion,
        int $spaceId,
        int $rulesRevision,
        ?array $rolls = null,
    ): array {
        $before = $this->battles->participants->find($battleId);
        $turnOrder = $this->nextOrder($current, $participants, $spaceId, $rulesRevision, $expectedVersion, $rolls);
        $battle = $this->battles->advanceVersion($battleId, $expectedVersion);
        $this->replaceRoster($current, $battleId, $participants, $turnOrder);
        $this->syncScene($gameId, $current, $before, $participants);

        return [$battle, $turnOrder];
    }

    /**
     * Итог смены состава с порядком.
     *
     * @param GameBattleRecord $battle Бой после записи.
     * @param list<array<string, mixed>>|null $turnOrder Порядок или null.
     * @param int|null $sceneId Сцена или null.
     *
     * @return array<string, mixed> Итог.
     */
    private function rosterResult(GameBattleRecord $battle, ?array $turnOrder, ?int $sceneId): array
    {
        $result = $this->opened($battle->getId(), $battle->getStateVersion(), $sceneId);
        if ($turnOrder !== null) {
            $result['order'] = $turnOrder;
        }

        return $result;
    }

    /**
     * Пишет команду смены состава.
     *
     * @param int $gameId Игра.
     * @param int $sessionId Сессия.
     * @param int $battleId Бой.
     * @param string $idempotencyKey Ключ.
     * @param list<array{type: string, id: int}> $participants Состав.
     * @param int $expectedVersion Версия.
     * @param array<string, mixed> $result Итог.
     *
     * @return void
     */
    private function recordRoster(
        int $gameId,
        int $sessionId,
        int $battleId,
        string $idempotencyKey,
        array $participants,
        int $expectedVersion,
        array $result,
    ): void {
        $this->commands->add(
            $gameId,
            $sessionId,
            'battle',
            $idempotencyKey,
            $this->rosterBody($battleId, $participants, $expectedVersion),
            $result,
        );
    }

    /**
     * Снимает заклинания выбывших участников.
     *
     * @param int $battleId Бой.
     * @param list<array{type: string, id: int}> $participants Новый состав.
     *
     * @return void
     *
     * @throws GameInvalidException Если строка битая.
     */
    private function dropDepartedSpells(int $battleId, array $participants): void
    {
        $kept = [];
        foreach ($participants as $participant) {
            $kept[$participant['type'] . ':' . $participant['id']] = true;
        }

        foreach ($this->battles->participants->find($battleId) as $participant) {
            if (isset($kept[$participant['type'] . ':' . $participant['id']])) {
                continue;
            }

            $this->activeSpells->deleteForCaster($battleId, $participant['type'], $participant['id']);
            $this->activeEffects->deleteForTarget($battleId, $participant['type'], $participant['id']);
        }
    }

    /**
     * Вставляет бой, состав и, если задана, сцену.
     *
     * @param int $gameId Игра.
     * @param int $sessionId Сессия.
     * @param list<array{type: string, id: int}> $participants Состав.
     * @param int|null $sceneId Сцена или null.
     *
     * @return GameBattleRecord Открытый бой.
     *
     * @throws GameInvalidException Если сцена не готова.
     * @throws GameNotFoundException Если сессии нет.
     */
    private function openBattle(
        int $gameId,
        int $sessionId,
        array $participants,
        ?int $sceneId,
    ): GameBattleRecord {
        if ($sceneId !== null) {
            $this->scene->link($gameId, $sceneId);
        }

        $battle = $this->battles->add($sessionId, $sceneId);
        $this->battles->participants->replace($battle->getId(), $participants);
        if ($sceneId !== null) {
            $this->scene->syncParticipants($gameId, $sceneId, [], $participants);
        }

        return $battle;
    }

    /**
     * Синхронизирует состав сцены, если бой к ней привязан.
     *
     * @param int $gameId Игра.
     * @param GameBattleRecord $current Бой до записи.
     * @param list<array{type: string, id: int}> $before Прежний состав.
     * @param list<array{type: string, id: int}> $after Новый состав.
     *
     * @return void
     *
     * @throws GameInvalidException Если сцена не готова.
     */
    private function syncScene(
        int $gameId,
        GameBattleRecord $current,
        array $before,
        array $after,
    ): void {
        $sceneId = $current->getSceneId();
        if ($sceneId === null) {
            return;
        }

        $this->scene->syncParticipants($gameId, $sceneId, $before, $after);
    }

    /**
     * Меняет состав и хвост порядка.
     *
     * @param GameBattleRecord $current Прежняя строка.
     * @param int $battleId Бой.
     * @param list<array{type: string, id: int}> $participants Новый состав.
     * @param list<array<string, mixed>>|null $turnOrder Новый порядок или null.
     *
     * @return void
     *
     * @throws GameNotFoundException Если боя нет.
     * @throws GameInvalidException Если поле.
     */
    private function replaceRoster(
        GameBattleRecord $current,
        int $battleId,
        array $participants,
        ?array $turnOrder,
    ): void {
        $this->dropDepartedSpells($battleId, $participants);
        $this->battles->participants->replace($battleId, $participants);
        if ($turnOrder === null) {
            return;
        }

        $cursor = $this->keptCursor($current, $turnOrder);
        $this->battles->replaceTurnOrder($battleId, $turnOrder, $cursor['index'], $cursor['round']);
        $this->battles->replaceActionDebt($battleId, $this->debtOfRoster($current, $turnOrder));
        $this->battles->replaceActionProgress($battleId, $this->progressOfRoster($current, $turnOrder));
    }

    /**
     * Версия и порядок после первого броска.
     *
     * @param int $battleId Бой.
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     * @param list<array{type: string, id: int}> $participants Состав.
     * @param array<mixed>|null $rolls Способы или null.
     *
     * @return array{0: int, 1: list<array<string, mixed>>|null} Версия и порядок.
     *
     * @throws GameInvalidException Если карточка или пул чужие.
     * @throws GameNotFoundException Если ревизии или листа нет.
     * @throws GameBattleConflictException Если версия другая.
     */
    private function startOrder(
        int $battleId,
        int $spaceId,
        int $rulesRevision,
        array $participants,
        ?array $rolls,
    ): array {
        if ($rolls === null) {
            return [1, null];
        }

        $order = $this->order->rollAll($spaceId, $rulesRevision, $participants, $rolls);
        $saved = $this->battles->advanceVersion($battleId, 1);
        $this->battles->replaceTurnOrder($battleId, $order, 0, 1);

        return [$saved->getStateVersion(), $order];
    }

    /**
     * Тело старта в стабильном порядке ключей.
     *
     * @param list<array{type: string, id: int}> $participants Состав.
     * @param array<mixed>|null $rolls Способы или null.
     * @param int|null $sceneId Сцена или null.
     *
     * @return array<string, mixed> Тело.
     */
    private function bodyOf(array $participants, ?array $rolls, ?int $sceneId): array
    {
        $body = ['participants' => $participants];
        if ($rolls !== null) {
            $body['rolls'] = $rolls;
        }

        if ($sceneId !== null) {
            $body['sceneId'] = $sceneId;
        }

        return $body;
    }

    /**
     * Тело смены состава.
     *
     * @param int $battleId Бой.
     * @param list<array{type: string, id: int}> $participants Состав.
     * @param int $expectedVersion Версия.
     *
     * @return array<string, mixed> Тело.
     */
    private function rosterBody(int $battleId, array $participants, int $expectedVersion): array
    {
        return [
            'battleId' => $battleId,
            'participants' => $participants,
            'expectedVersion' => $expectedVersion,
        ];
    }

    /**
     * Новый порядок или null, пока колонка пуста. Версия сверяется до броска.
     *
     * @param GameBattleRecord $current Бой.
     * @param list<array{type: string, id: int}> $participants Новый состав.
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     * @param int $expectedVersion Ожидаемая версия.
     * @param array<mixed>|null $rolls Способы инициативы новых участников или null.
     *
     * @return list<array<string, mixed>>|null Порядок.
     *
     * @throws GameBattleConflictException Если версия другая.
     * @throws GameInvalidException Если проверка новых чужая.
     * @throws GameNotFoundException Если листа нет.
     */
    private function nextOrder(
        GameBattleRecord $current,
        array $participants,
        int $spaceId,
        int $rulesRevision,
        int $expectedVersion,
        ?array $rolls = null,
    ): ?array {
        if ($current->getStateVersion() !== $expectedVersion) {
            throw new GameBattleConflictException($current->getStateVersion());
        }

        $turnOrder = $current->getTurnOrder();
        if ($turnOrder === null) {
            return null;
        }

        return $this->order->appendJoined($spaceId, $rulesRevision, $turnOrder, $participants, $rolls);
    }

    /**
     * Персонаж в снимке, NPC этой игры.
     *
     * @param int $gameId Игра.
     * @param list<array{type: string, id: int}> $participants Состав.
     *
     * @return void
     *
     * @throws GameNotFoundException Если участника нет.
     */
    private function assertMembers(int $gameId, array $participants): void
    {
        foreach ($participants as $participant) {
            $this->assertMember($gameId, $participant['type'], $participant['id']);
        }
    }

    /**
     * Один участник.
     *
     * @param int $gameId Игра.
     * @param string $type character или npc.
     * @param int $id Id.
     *
     * @return void
     *
     * @throws GameNotFoundException Если участника нет.
     */
    private function assertMember(int $gameId, string $type, int $id): void
    {
        if ($type === 'character' && !$this->sessionRoster->isParticipant($gameId, $id)) {
            throw new GameNotFoundException('Game session character was not found');
        }

        if ($type === 'npc' && $this->npcs->getById($id)->getGameId() !== $gameId) {
            throw new GameNotFoundException('Game NPC was not found');
        }
    }

    /**
     * Прежняя пара в новом порядке, иначе индекс 0. Раунд не сдвигает.
     *
     * @param GameBattleRecord $current Бой до записи.
     * @param list<array<string, mixed>> $turnOrder Новый порядок.
     *
     * @return array{index: int, round: int} Курсор.
     */
    private function keptCursor(GameBattleRecord $current, array $turnOrder): array
    {
        $order = $current->getTurnOrder() ?? [];
        $previous = $order[$current->getActiveIndex()] ?? null;
        $index = 0;
        if (is_array($previous)) {
            foreach ($turnOrder as $offset => $entry) {
                if (
                    ($entry['type'] ?? null) === ($previous['type'] ?? null)
                    && ($entry['id'] ?? null) === ($previous['id'] ?? null)
                ) {
                    $index = $offset;
                    break;
                }
            }
        }

        $round = $current->getRound() > 0 ? $current->getRound() : 1;

        return ['index' => $index, 'round' => $round];
    }

    /**
     * Снимает слоты акторов, которых нет в новом порядке.
     *
     * @param GameBattleRecord $current Бой.
     * @param list<array<string, mixed>> $turnOrder Новый порядок.
     *
     * @return array<string, mixed> Карта.
     */
    private function debtOfRoster(GameBattleRecord $current, array $turnOrder): array
    {
        $kept = [];
        foreach ($turnOrder as $entry) {
            if (!is_string($entry['type'] ?? null) || !is_int($entry['id'] ?? null)) {
                continue;
            }

            $key = $entry['type'] . ':' . $entry['id'];
            if (array_key_exists($key, $current->getActionDebt())) {
                $kept[$key] = $current->getActionDebt()[$key];
            }
        }

        return $kept;
    }

    /**
     * Оставляет прогресс сопутствующих действий только у состава в новом порядке.
     *
     * @param GameBattleRecord $current Бой.
     * @param list<array<string, mixed>> $turnOrder Новый порядок.
     *
     * @return array<string, mixed> Карта.
     */
    private function progressOfRoster(GameBattleRecord $current, array $turnOrder): array
    {
        $kept = [];
        foreach ($turnOrder as $entry) {
            if (!is_string($entry['type'] ?? null) || !is_int($entry['id'] ?? null)) {
                continue;
            }

            $key = $entry['type'] . ':' . $entry['id'];
            if (array_key_exists($key, $current->getActionProgress())) {
                $kept[$key] = $current->getActionProgress()[$key];
            }
        }

        return $kept;
    }

    /**
     * Итог открытого боя.
     *
     * @param int $battleId Бой.
     * @param int $version Версия.
     * @param int|null $sceneId Сцена или null.
     *
     * @return array<string, mixed> JSON.
     */
    private function opened(int $battleId, int $version, ?int $sceneId): array
    {
        $result = [
            'battleId' => $battleId,
            'version' => $version,
            'ended' => false,
        ];
        if ($sceneId !== null) {
            $result['sceneId'] = $sceneId;
        }

        return $result;
    }
}
