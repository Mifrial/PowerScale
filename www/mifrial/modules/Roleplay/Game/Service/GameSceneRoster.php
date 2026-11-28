<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Exception\GameSceneConflictException;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * Состав сцены: персонажи и NPC, выбранные ведущим.
 *
 * Персонаж получает неразмещённую фигуру, NPC — подпись из своего листа.
 * Повторный выбор сохраняет позицию уже созданной фигуры.
 */
final class GameSceneRoster
{
    private const EDITABLE_PHASES = ['draft', 'preparing'];

    /**
     * Создаёт сервис.
     *
     * @param GameSceneAccess $access Права сцены.
     * @param GameSceneRepository $scenes Сцены.
     * @param GamePieceRepository $pieces Фигуры.
     * @param GameCharacterRepository $characters Строки персонажей.
     * @param GameNpcRepository $npcs NPC игры.
     * @param ITransactionRunner $transactionRunner Единица работы.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneAccess $access,
        private readonly GameSceneRepository $scenes,
        private readonly GamePieceRepository $pieces,
        private readonly GameCharacterRepository $characters,
        private readonly GameNpcRepository $npcs,
        private readonly ITransactionRunner $transactionRunner,
    ) {
    }

    /**
     * Заменяет состав сцены и поднимает `state_version`.
     *
     * @param RequestActor $actor Актор.
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param array<int, array{kind: string, id: int}> $roster Состав.
     *
     * @return array<int, GamePieceRecord> Фигуры сцены после записи.
     *
     * @throws GameInvalidException Если состав или фаза недопустимы.
     * @throws GameSceneConflictException Если версия состояния устарела.
     */
    public function setRoster(
        RequestActor $actor,
        int $sceneId,
        int $expectedStateVersion,
        array $roster,
    ): array {
        $scene = $this->access->requireSceneForEdit($actor, $sceneId);
        if (!in_array($scene->getStatus(), self::EDITABLE_PHASES, true)) {
            throw new GameInvalidException('Game scene roster is locked');
        }

        $entries = $this->normalize($scene, $roster);

        return $this->transactionRunner->run(
            fn (): array => $this->replace($sceneId, $expectedStateVersion, $entries),
        );
    }

    /**
     * Пишет состав в транзакции.
     *
     * @param int $sceneId Сцена.
     * @param int $expectedStateVersion Версия состояния у клиента.
     * @param array<int, array{pieceKind: string, actorKind: string, actorId: int, label: string}> $entries Состав.
     *
     * @return array<int, GamePieceRecord> Фигуры сцены.
     */
    private function replace(int $sceneId, int $expectedStateVersion, array $entries): array
    {
        $this->scenes->advanceState($sceneId, $expectedStateVersion, []);
        $existing = $this->pieces->findByScene($sceneId);
        $wanted = [];
        foreach ($entries as $entry) {
            $wanted[$entry['actorKind'] . ':' . $entry['actorId']] = true;
        }

        $existingKeys = [];
        foreach ($existing as $piece) {
            $this->removeStale($piece, $wanted);
            $existingKeys[$piece->getActorKind() . ':' . $piece->getActorId()] = true;
        }

        foreach ($entries as $entry) {
            $key = $entry['actorKind'] . ':' . $entry['actorId'];
            if (!isset($existingKeys[$key])) {
                $this->pieces->add($sceneId, $this->pieceFields($entry));
            }
        }

        return $this->pieces->findByScene($sceneId);
    }

    /**
     * Удаляет фигуру, которой больше нет в составе.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param array<string, true> $wanted Нужные пары.
     *
     * @return void
     */
    private function removeStale(GamePieceRecord $piece, array $wanted): void
    {
        if ($piece->getActorKind() === null || $piece->getActorId() === null) {
            return;
        }

        $key = $piece->getActorKind() . ':' . $piece->getActorId();
        if (!isset($wanted[$key])) {
            $this->pieces->delete($piece->getId());
        }
    }

    /**
     * Поля новой фигуры состава.
     *
     * @param array{pieceKind: string, actorKind: string, actorId: int, label: string} $entry Запись.
     *
     * @return array<string, mixed> Поля.
     */
    private function pieceFields(array $entry): array
    {
        return [
            'piece_kind' => $entry['pieceKind'],
            'actor_kind' => $entry['actorKind'],
            'actor_id' => $entry['actorId'],
            'label' => $entry['label'],
            'control_mode' => 'master',
            'control_user_ids' => [],
        ];
    }

    /**
     * Проверяет и разворачивает состав.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param array<int, mixed> $roster Состав.
     *
     * @return array<int, array{pieceKind: string, actorKind: string, actorId: int, label: string}> Записи.
     *
     * @throws GameInvalidException Если состав недопустим.
     */
    private function normalize(GameSceneRecord $scene, array $roster): array
    {
        if (!array_is_list($roster)) {
            throw new GameInvalidException('Game scene roster is invalid');
        }

        $entries = [];
        $seen = [];
        foreach ($roster as $entry) {
            $resolved = $this->resolveEntry($scene, $entry);
            $key = $resolved['actorKind'] . ':' . $resolved['actorId'];
            if (isset($seen[$key])) {
                throw new GameInvalidException('Game scene roster is duplicated');
            }

            $seen[$key] = true;
            $entries[] = $resolved;
        }

        return $entries;
    }

    /**
     * Разворачивает одну пару состава.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param mixed $entry Элемент.
     *
     * @return array{pieceKind: string, actorKind: string, actorId: int, label: string} Запись.
     *
     * @throws GameInvalidException Если пара недопустима.
     */
    private function resolveEntry(GameSceneRecord $scene, mixed $entry): array
    {
        $kind = is_array($entry) ? ($entry['kind'] ?? null) : null;
        $id = is_array($entry) ? ($entry['id'] ?? null) : null;
        if (($kind !== 'character' && $kind !== 'npc') || !is_int($id) || $id < 1) {
            throw new GameInvalidException('Game scene roster entry is invalid');
        }

        return $kind === 'character'
            ? $this->characterEntry($scene, $id)
            : $this->npcEntry($scene, $id);
    }

    /**
     * Фигура персонажа из состава.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $characterId Персонаж.
     *
     * @return array{pieceKind: string, actorKind: string, actorId: int, label: string} Запись.
     *
     * @throws GameInvalidException Если персонаж недопустим.
     */
    private function characterEntry(GameSceneRecord $scene, int $characterId): array
    {
        try {
            $record = $this->characters->getByPair($scene->getGameId(), $characterId);
        } catch (GameNotFoundException $exception) {
            throw new GameInvalidException('Game scene roster character is not in game', $exception);
        }

        if ($record->getStatus() !== 'active') {
            throw new GameInvalidException('Game scene roster character is not active');
        }

        return [
            'pieceKind' => 'character',
            'actorKind' => 'character',
            'actorId' => $record->getId(),
            'label' => '',
        ];
    }

    /**
     * Фигура NPC из состава.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $npcId NPC.
     *
     * @return array{pieceKind: string, actorKind: string, actorId: int, label: string} Запись.
     *
     * @throws GameInvalidException Если NPC чужой игры.
     */
    private function npcEntry(GameSceneRecord $scene, int $npcId): array
    {
        try {
            $npc = $this->npcs->getById($npcId);
        } catch (GameNotFoundException $exception) {
            throw new GameInvalidException('Game scene roster NPC is not found', $exception);
        }

        if ($npc->getGameId() !== $scene->getGameId()) {
            throw new GameInvalidException('Game scene roster NPC belongs to another game');
        }

        return [
            'pieceKind' => 'npc',
            'actorKind' => 'npc',
            'actorId' => $npc->getId(),
            'label' => $npc->getName(),
        ];
    }
}
