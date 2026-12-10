<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterAppearance;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;

/**
 * Внешность фигур сцены из живых листов персонажей и NPC.
 *
 * Фигура хранит только id листа, а внешность принадлежит листу: так смена
 * цвета или набора видна на карте без синхронизации копий. Читается пачкой на
 * сцену, а не запросом на каждую фигуру.
 */
final class GameSceneAppearances
{
    /**
     * Создаёт чтение.
     *
     * @param GameSceneRepository $scenes Сцены.
     * @param GameCharacterRepository $gameCharacters Строки персонажей игры.
     * @param GameNpcRepository $npcs NPC игры.
     * @param ICharacters $characters Живые листы персонажей.
     *
     * @return void
     */
    public function __construct(
        private readonly GameSceneRepository $scenes,
        private readonly GameCharacterRepository $gameCharacters,
        private readonly GameNpcRepository $npcs,
        private readonly ICharacters $characters,
    ) {
    }

    /**
     * Внешность пачки фигур сцены.
     *
     * @param int $gameId Игра.
     * @param array<int, GamePieceRecord> $pieces Фигуры.
     *
     * @return array<int, array<string, mixed>> Id фигуры → JSON внешности.
     *
     * @throws \Mifrial\Roleplay\Game\Exception\GameNotFoundException Если строки игры нет.
     * @throws \Mifrial\Roleplay\Game\Exception\GameInvalidException Если строки битые.
     */
    public function map(int $gameId, array $pieces): array
    {
        $wantedCharacters = [];
        $wantedNpcs = [];
        foreach ($pieces as $piece) {
            $actorId = $piece->getActorId();
            if ($actorId === null) {
                continue;
            }

            if ($piece->getActorKind() === 'character') {
                $wantedCharacters[$actorId] = true;
            } elseif ($piece->getActorKind() === 'npc') {
                $wantedNpcs[$actorId] = true;
            }
        }

        if ($wantedCharacters === [] && $wantedNpcs === []) {
            return [];
        }

        $characterIdByRow = [];
        if ($wantedCharacters !== []) {
            foreach ($this->gameCharacters->getListByGame($gameId, null) as $row) {
                if (isset($wantedCharacters[$row->getId()])) {
                    $characterIdByRow[$row->getId()] = $row->getCharacterId();
                }
            }
        }

        $sheets = $characterIdByRow === [] ? [] : $this->characters->getMany(array_values($characterIdByRow));

        $npcRecords = [];
        if ($wantedNpcs !== []) {
            foreach ($this->npcs->getListByGame($gameId) as $record) {
                if (isset($wantedNpcs[$record->getId()])) {
                    $npcRecords[$record->getId()] = $record;
                }
            }
        }

        $appearances = [];
        foreach ($pieces as $piece) {
            $appearance = $this->appearanceOf($piece, $characterIdByRow, $sheets, $npcRecords);
            if ($appearance !== null) {
                $appearances[$piece->getId()] = $appearance;
            }
        }

        return $appearances;
    }

    /**
     * Внешность одной фигуры — для ответов мутаций.
     *
     * @param GamePieceRecord $piece Фигура.
     *
     * @return array<string, mixed>|null JSON внешности или null без листа.
     *
     * @throws \Mifrial\Roleplay\Game\Exception\GameNotFoundException Если сцены нет.
     */
    public function forPiece(GamePieceRecord $piece): ?array
    {
        $gameId = $this->scenes->getById($piece->getSceneId())->getGameId();
        $appearances = $this->map($gameId, [$piece]);

        return $appearances[$piece->getId()] ?? null;
    }

    /**
     * Внешность одной фигуры из уже прочитанных листов.
     *
     * @param GamePieceRecord $piece Фигура.
     * @param array<int, int> $characterIdByRow Строка персонажа → персонаж.
     * @param array<int, \Mifrial\Roleplay\Character\Dto\CharacterRecord> $sheets Листы.
     * @param array<int, \Mifrial\Roleplay\Game\Dto\GameNpcRecord> $npcs NPC.
     *
     * @return array<string, mixed>|null JSON или null, если листа нет.
     */
    private function appearanceOf(
        GamePieceRecord $piece,
        array $characterIdByRow,
        array $sheets,
        array $npcs,
    ): ?array {
        $actorId = $piece->getActorId();
        if ($actorId === null) {
            return null;
        }

        if ($piece->getActorKind() === 'character') {
            $characterId = $characterIdByRow[$actorId] ?? null;
            $record = $characterId === null ? null : ($sheets[$characterId] ?? null);
            if ($record === null) {
                return null;
            }

            return CharacterAppearance::resolve($record->getChoices()['appearance'] ?? null, $characterId)
                ->toArray();
        }

        if ($piece->getActorKind() === 'npc') {
            $record = $npcs[$actorId] ?? null;
            if ($record === null) {
                return null;
            }

            $version = $record->getVersion();
            $choices = is_array($version['choices'] ?? null) ? $version['choices'] : [];

            return CharacterAppearance::resolve($choices['appearance'] ?? null, $actorId)->toArray();
        }

        return null;
    }
}
