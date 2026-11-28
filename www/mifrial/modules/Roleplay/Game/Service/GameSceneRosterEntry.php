<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GameSceneRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Разворачивает пару состава в фигуру сцены.
 *
 * Общая точка для ручного состава ведущего и синхронизации с боем: участник
 * боя хранит `Character` id, а фигура — `game_character.id`.
 */
final class GameSceneRosterEntry
{
    /**
     * Создаёт разбор.
     *
     * @param GameCharacterRepository $characters Строки персонажей.
     * @param GameNpcRepository $npcs NPC игры.
     *
     * @return void
     */
    public function __construct(
        private readonly GameCharacterRepository $characters,
        private readonly GameNpcRepository $npcs,
    ) {
    }

    /**
     * Поля фигуры по паре состава.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param mixed $entry Пара `kind`/`id`.
     *
     * @return array{pieceKind: string, actorKind: string, actorId: int, label: string} Запись.
     *
     * @throws GameInvalidException Если пара недопустима.
     */
    public function resolve(GameSceneRecord $scene, mixed $entry): array
    {
        $kind = is_array($entry) ? ($entry['kind'] ?? null) : null;
        $id = is_array($entry) ? ($entry['id'] ?? null) : null;
        if (($kind !== 'character' && $kind !== 'npc') || !is_int($id) || $id < 1) {
            throw new GameInvalidException('Game scene roster entry is invalid');
        }

        return $kind === 'character'
            ? $this->character($scene, $id)
            : $this->npc($scene, $id);
    }

    /**
     * Id субъекта фигуры для пары боя.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param string $type Character или NPC.
     * @param int $id Id участника боя.
     *
     * @return int|null Id субъекта фигуры или null.
     */
    public function actorId(GameSceneRecord $scene, string $type, int $id): ?int
    {
        if ($type === 'npc') {
            return $id;
        }

        try {
            return $this->characters->getByPair($scene->getGameId(), $id)->getId();
        } catch (GameNotFoundException) {
            return null;
        }
    }

    /**
     * Поля строки `game_piece`.
     *
     * @param array{pieceKind: string, actorKind: string, actorId: int, label: string} $entry Запись.
     *
     * @return array<string, mixed> Поля.
     */
    public function fields(array $entry): array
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
     * Фигура персонажа из состава.
     *
     * @param GameSceneRecord $scene Сцена.
     * @param int $characterId Персонаж.
     *
     * @return array{pieceKind: string, actorKind: string, actorId: int, label: string} Запись.
     *
     * @throws GameInvalidException Если персонаж недопустим.
     */
    private function character(GameSceneRecord $scene, int $characterId): array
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
    private function npc(GameSceneRecord $scene, int $npcId): array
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
