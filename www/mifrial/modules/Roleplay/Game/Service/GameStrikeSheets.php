<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameActiveSpellRepository;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameMemberRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Снимки листов удара и проверка их версий.
 */
final class GameStrikeSheets
{
    public readonly GameStrikeSheetConflicts $conflicts;

    /**
     * Создаёт чтение листов.
     *
     * @param GameStrikeRules $rules Карточки удара.
     * @param GameNpcRepository $npcs NPC.
     * @param GameCharacterRepository $characters Персонажи игры.
     * @param GameMemberRepository $members Участники.
     * @param ConflictSheetProjection $conflictProjection Проекция конфликтов.
     * @param GameActiveEffectStates $states Состояния цели из наложенных эффектов.
     *
     * @return void
     */
    public function __construct(
        private readonly GameStrikeRules $rules,
        private readonly GameNpcRepository $npcs,
        private readonly GameCharacterRepository $characters,
        private readonly GameMemberRepository $members,
        private readonly ConflictSheetProjection $conflictProjection,
        private readonly GameActiveEffectStates $states,
        private readonly GameActiveSpellRepository $spells,
        private readonly GameSpellEffect $effects,
    ) {
        $this->conflicts = new GameStrikeSheetConflicts(
            $this,
            $this->characters,
            $this->members,
            $this->npcs,
            $this->conflictProjection,
        );
    }

    /**
     * Авторитетный лист защитника одиночного удара.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $open Строка удара.
     *
     * @return array<string, mixed> Лист.
     *
     * @throws GameInvalidException Если строка битая.
     * @throws GameNotFoundException Если цели нет.
     */
    public function getDefenderSheet(GameRecord $game, array $open): array
    {
        $kind = $open['defender_kind'] ?? null;
        $id = $open['defender_id'] ?? null;
        if (!is_string($kind) || !is_int($id)) {
            throw new GameInvalidException('Game strike defender is invalid');
        }

        if ($kind === 'character') {
            $snapshot = $this->rules->data->characterSnapshot($id);

            return $this->withRuntimeStates(
                $game->getId(),
                $snapshot['spaceId'],
                $snapshot['rulesRevision'],
                'character',
                $id,
                $snapshot['sheet'],
                $snapshot['choices'],
            );
        }

        $snapshot = $this->getNpcSnapshot($game->getId(), $id);
        $document = $snapshot['sheet'];
        $sheet = is_array($document['sheet'] ?? null) ? $document['sheet'] : $document;

        return $this->getNpcSheet($game->getId(), $id, $sheet);
    }

    /**
     * Авторитетный лист цели широкого удара.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $target Цель.
     *
     * @return array<string, mixed> Лист.
     *
     * @throws GameInvalidException Если документ битый.
     * @throws GameNotFoundException Если цели нет.
     */
    public function getTargetSheet(GameRecord $game, array $target): array
    {
        return $this->targetDocument($game, $target)['sheet'];
    }

    /**
     * Лист цели и срез его владельца.
     *
     * Снимок читается один раз: и лист, и правила берутся из строки цели.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $target Цель.
     *
     * @return array{sheet: array<string, mixed>, slice: CharacterRuleSlice} Документ и срез.
     *
     * @throws GameInvalidException Если документ битый.
     * @throws GameNotFoundException Если цели нет.
     */
    public function targetDocument(GameRecord $game, array $target): array
    {
        $snapshot = $this->snapshot($game, $target['type'], $target['id']);
        $slice = $this->ownerSlice($game, $snapshot);
        $sheet = $snapshot['sheet']['sheet'] ?? null;
        $choices = $snapshot['sheet']['choices'] ?? null;
        if (!is_array($sheet) || !is_array($choices)) {
            throw new GameInvalidException('Game strike target sheet is invalid');
        }

        return [
            'sheet' => $this->withRuntimeStates(
                $game->getId(),
                $slice->getSpaceId(),
                $slice->getRevision(),
                $target['type'],
                $target['id'],
                $sheet,
                $choices,
            ),
            'slice' => $slice,
        ];
    }

    /**
     * Лист NPC этой игры с состояниями цели.
     *
     * @param int $gameId Игра.
     * @param int $npcId NPC.
     * @param array<string, mixed>|null $sheet Лист из снимка или null.
     *
     * @return array<string, mixed> Лист.
     *
     * @throws GameInvalidException Если строка чужая или снимка нет.
     * @throws GameNotFoundException Если строки нет.
     */
    public function getNpcSheet(int $gameId, int $npcId, ?array $sheet = null): array
    {
        $npc = $this->npcs->getById($npcId);
        $version = $npc->getVersion();
        $sheet ??= $version['sheet'] ?? null;
        if ($npc->getGameId() !== $gameId || !is_array($sheet)) {
            throw new GameInvalidException('Game strike npc sheet is missing');
        }

        $spaceId = $version['spaceId'] ?? null;
        $revision = $version['rulesRevision'] ?? null;
        $choices = $version['choices'] ?? null;
        if (!is_int($spaceId) || !is_int($revision) || !is_array($choices)) {
            return $sheet;
        }

        return $this->withRuntimeStates($gameId, $spaceId, $revision, 'npc', $npcId, $sheet, $choices);
    }

    /**
     * Строки состояний участника из наложенных эффектов.
     *
     * @param GameRecord $game Игра.
     * @param string $kind Вид участника.
     * @param int $id Идентификатор.
     *
     * @return array<int, array<string, mixed>> Строки состояний.
     */
    public function runtimeStates(GameRecord $game, string $kind, int $id): array
    {
        return $this->states->rowsOf($game, $kind, $id);
    }

    /**
     * Лист с наложенными состояниями цели.
     *
     * @param GameRecord $game Игра.
     * @param string $kind Вид цели.
     * @param int $id Идентификатор цели.
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, mixed> $choices Выборы.
     * @param int|null $spaceId Мир листа или null.
     * @param int|null $rulesRevision Ревизия листа или null.
     *
     * @return array<string, mixed> Лист с состояниями.
     */
    public function project(
        GameRecord $game,
        string $kind,
        int $id,
        array $sheet,
        array $choices,
        ?int $spaceId = null,
        ?int $rulesRevision = null,
    ): array {
        return $this->withRuntimeStates(
            $game->getId(),
            $spaceId ?? $game->getSpaceId(),
            $rulesRevision ?? $game->getRulesRevision(),
            $kind,
            $id,
            $sheet,
            $choices,
        );
    }

    /**
     * Добавляет состояния цели из наложенных эффектов.
     *
     * @param int $gameId Игра.
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     * @param string $kind Вид цели.
     * @param int $id Идентификатор цели.
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, mixed> $choices Выборы.
     *
     * @return array<string, mixed> Лист.
     */
    private function withRuntimeStates(
        int $gameId,
        int $spaceId,
        int $rulesRevision,
        string $kind,
        int $id,
        array $sheet,
        array $choices,
    ): array {
        $slice = $this->rules->data->ruleSlice($spaceId, $rulesRevision);
        $rows = $this->states->rows($gameId, $spaceId, $rulesRevision, $kind, $id);
        $runtimeDefense = $this->effects->runtimeDefenses(
            $slice,
            $this->spells->findForGameCaster($gameId, $kind, $id),
            $sheet,
        );
        if ($rows === [] && is_array($sheet['stateFields'] ?? null)) {
            return $this->withRuntimeDefense($sheet, $runtimeDefense);
        }

        $sheet = $this->rules->participants->applyRuntimeStates($slice, $sheet, $choices, $rows);

        return $this->withRuntimeDefense($sheet, $runtimeDefense);
    }

    /**
     * Кладёт временные слои защиты в лист; пустой набор убирает старый.
     *
     * @param array<string, mixed> $sheet Лист.
     * @param array<int, array{sourceCode: string, value: array{base: int, size: int}}> $runtimeDefense Слои.
     *
     * @return array<string, mixed> Лист.
     */
    private function withRuntimeDefense(array $sheet, array $runtimeDefense): array
    {
        if ($runtimeDefense === []) {
            unset($sheet['runtimeDefense']);

            return $sheet;
        }

        $sheet['runtimeDefense'] = $runtimeDefense;

        return $sheet;
    }

    /**
     * Выборы NPC этой игры.
     *
     * @param int $gameId Игра.
     * @param int $npcId NPC.
     *
     * @return array<string, mixed> Выборы.
     *
     * @throws GameInvalidException Если снимка нет.
     * @throws GameNotFoundException Если строки нет.
     */
    public function getNpcChoices(int $gameId, int $npcId): array
    {
        $npc = $this->npcs->getById($npcId);
        $choices = $npc->getGameId() === $gameId ? ($npc->getVersion()['choices'] ?? null) : null;
        if (!is_array($choices)) {
            throw new GameInvalidException('Game strike npc choices are missing');
        }

        return $choices;
    }

    /**
     * Снимок листа персонажа.
     *
     * @param int $characterId Персонаж.
     *
     * @return array<string, mixed> Снимок.
     *
     * @throws GameNotFoundException Если персонажа нет.
     */
    public function getCharacterSnapshot(int $characterId): array
    {
        $snapshot = $this->rules->data->characterSnapshot($characterId);

        return [
            'actualVersion' => $snapshot['actualVersion'],
            'rulesRevision' => $snapshot['rulesRevision'],
            'spaceId' => $snapshot['spaceId'],
            'sheet' => [
                'choices' => $snapshot['choices'],
                'sheet' => $snapshot['sheet'],
            ],
        ];
    }

    /**
     * Снимок листа NPC этой игры.
     *
     * @param int $gameId Игра.
     * @param int $npcId NPC.
     *
     * @return array<string, mixed> Снимок.
     *
     * @throws GameNotFoundException Если NPC чужой или отсутствует.
     */
    public function getNpcSnapshot(int $gameId, int $npcId): array
    {
        $npc = $this->npcs->getById($npcId);
        if ($npc->getGameId() !== $gameId) {
            throw new GameNotFoundException('Game strike npc was not found');
        }

        $document = $npc->getVersion();
        $choices = $document['choices'] ?? [];
        $sheet = $document['sheet'] ?? [];

        return [
            'actualVersion' => $npc->getActualVersion(),
            'rulesRevision' => is_int($document['rulesRevision'] ?? null) ? $document['rulesRevision'] : 0,
            'spaceId' => is_int($document['spaceId'] ?? null) ? $document['spaceId'] : 0,
            'sheet' => [
                'choices' => is_array($choices) ? $choices : [],
                'sheet' => is_array($sheet) ? $sheet : [],
            ],
        ];
    }

    /**
     * Снимок листа участника без различия вида.
     *
     * @param GameRecord $game Игра.
     * @param string $kind Вид участника: character или npc.
     * @param int $id Идентификатор.
     *
     * @return array<string, mixed> Снимок.
     *
     * @throws GameInvalidException Если вид чужой.
     * @throws GameNotFoundException Если строки нет.
     */
    public function snapshot(GameRecord $game, string $kind, int $id): array
    {
        if ($kind === 'character') {
            return $this->getCharacterSnapshot($id);
        }

        if ($kind !== 'npc') {
            throw new GameInvalidException('Game strike participant is invalid');
        }

        return $this->getNpcSnapshot($game->getId(), $id);
    }

    /**
     * Срез ревизии владельца листа.
     *
     * Снимок несёт мир и ревизию своей строки: лист персонажа или NPC
     * считается по его правилам, а не по правилам игры, если они разные.
     *
     * @param GameRecord $game Игра.
     * @param array<string, mixed> $snapshot Снимок листа.
     *
     * @return CharacterRuleSlice Срез.
     */
    public function ownerSlice(GameRecord $game, array $snapshot): CharacterRuleSlice
    {
        $spaceId = is_int($snapshot['spaceId'] ?? null) && $snapshot['spaceId'] > 0
            ? $snapshot['spaceId']
            : $game->getSpaceId();
        $revision = is_int($snapshot['rulesRevision'] ?? null) && $snapshot['rulesRevision'] > 0
            ? $snapshot['rulesRevision']
            : $game->getRulesRevision();

        return $this->rules->data->ruleSlice($spaceId, $revision);
    }

    /**
     * Уровни способностей участника.
     *
     * @param GameRecord $game Игра.
     * @param string $kind Вид участника: character или npc.
     * @param int $id Идентификатор.
     *
     * @return array<string, int> Уровни.
     *
     * @throws GameInvalidException Если вид чужой.
     * @throws GameNotFoundException Если строки нет.
     */
    public function abilityLevels(GameRecord $game, string $kind, int $id): array
    {
        $levels = $this->snapshot($game, $kind, $id)['sheet']['sheet']['abilityLevels'] ?? null;

        return is_array($levels) ? $levels : [];
    }

    /**
     * Версия листа NPC одиночного удара.
     *
     * @param int $gameId Игра.
     * @param int $npcId NPC.
     *
     * @return int Версия.
     *
     * @throws GameNotFoundException Если строки нет или она чужая.
     */
    public function getNpcVersion(int $gameId, int $npcId): int
    {
        $npc = $this->npcs->getById($npcId);
        if ($npc->getGameId() !== $gameId) {
            throw new GameNotFoundException('Game strike npc was not found');
        }

        return $npc->getActualVersion();
    }
}
