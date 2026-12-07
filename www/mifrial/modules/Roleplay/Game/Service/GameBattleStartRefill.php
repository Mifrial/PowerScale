<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Восстанавливает пул хода всем участникам в начале боя.
 *
 * Код ресурса не зашит: берётся единственная карточка с `turn_refill`.
 */
final class GameBattleStartRefill
{
    /**
     * Создаёт восстановление.
     *
     * @param ICharacters $characters Листы персонажей.
     * @param ICharacterRuleSlices $ruleSlices Срезы ревизий.
     * @param GameNpcRepository $npcs NPC.
     * @param GameNpcSheetRefresh $refresh Свежий лист NPC.
     * @param GameStrikeSheetWrites $sheets Запись листа.
     * @param GameActionDebt $debt Код пула хода.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacters $characters,
        private readonly ICharacterRuleSlices $ruleSlices,
        private readonly GameNpcRepository $npcs,
        private readonly GameNpcSheetRefresh $refresh,
        private readonly GameStrikeSheetWrites $sheets,
        private readonly GameActionDebt $debt,
    ) {
    }

    /**
     * Полный пул хода каждому участнику.
     *
     * @param GameRecord $game Игра.
     * @param list<array{type: string, id: int}> $participants Состав.
     *
     * @return void
     *
     * @throws GameNotFoundException Если листа или ревизии нет.
     * @throws GameInvalidException Если лист или карточка битые.
     */
    public function refill(GameRecord $game, array $participants): void
    {
        foreach ($participants as $participant) {
            $this->refillParticipant($game, $participant);
        }
    }

    /**
     * Восстанавливает пул одного участника.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $participant Участник.
     *
     * @return void
     *
     * @throws GameNotFoundException Если листа или ревизии нет.
     * @throws GameInvalidException Если лист или карточка битые.
     */
    private function refillParticipant(GameRecord $game, array $participant): void
    {
        $snapshot = $this->snapshot($game, $participant);
        if ($snapshot === null) {
            return;
        }

        $code = $this->debt->refillCode($snapshot['slice']);
        if ($code === null || $this->current($snapshot['sheet'], $code) === null) {
            return;
        }

        $operations = [['kind' => 'refillTurnResource']];
        $before = $this->current($snapshot['sheet'], $code);
        $preview = $this->sheets->previewDocument($game, [
            'rulesRevision' => $snapshot['rulesRevision'],
            'choices' => $snapshot['choices'],
            'sheet' => $snapshot['sheet'],
        ], $operations);
        $after = $this->current($preview['sheet'], $code);
        if ($after === null || $after === $before) {
            return;
        }

        $this->sheets->write(
            $game,
            $participant['type'],
            $participant['id'],
            $snapshot['actualVersion'],
            $operations,
        );
    }

    /**
     * Снимок листа участника: версия, ревизия, выборы и лист.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $participant Участник.
     *
     * @return array{
     *     actualVersion: int,
     *     rulesRevision: int,
     *     choices: array<string, mixed>,
     *     sheet: array<string, mixed>,
     *     slice: CharacterRuleSlice
     * }|null Снимок или null, если у NPC нет мира.
     *
     * @throws GameNotFoundException Если листа или ревизии нет.
     * @throws GameInvalidException Если лист битый.
     */
    private function snapshot(GameRecord $game, array $participant): ?array
    {
        $document = $this->document($game, $participant);
        if ($document === null) {
            return null;
        }

        [$spaceId, $rulesRevision, $choices, $sheet, $actualVersion] = $document;

        return [
            'actualVersion' => $actualVersion,
            'rulesRevision' => $rulesRevision,
            'choices' => $choices,
            'sheet' => $sheet,
            'slice' => $this->slice($spaceId, $rulesRevision),
        ];
    }

    /**
     * Документ участника без среза правил.
     *
     * @param GameRecord $game Игра.
     * @param array{type: string, id: int} $participant Участник.
     *
     * @return array{0: int, 1: int, 2: array<string, mixed>, 3: array<string, mixed>, 4: int}|null Мир, ревизия, выборы, лист, версия.
     *
     * @throws GameNotFoundException Если строки нет.
     */
    private function document(GameRecord $game, array $participant): ?array
    {
        if ($participant['type'] === 'character') {
            $record = $this->characters->get($participant['id']);

            return [
                $record->getSpaceId(),
                $record->getRulesRevision(),
                $record->getChoices(),
                $record->getSheet(),
                $record->getActualVersion(),
            ];
        }

        $npc = $this->npcs->getById($participant['id']);
        if ($npc->getGameId() !== $game->getId()) {
            throw new GameNotFoundException('Game battle participant was not found');
        }

        $document = $this->refresh->apply($npc->getVersion());
        $choices = $document['choices'] ?? null;
        $sheet = $document['sheet'] ?? null;
        $spaceId = $document['spaceId'] ?? null;
        $rulesRevision = $document['rulesRevision'] ?? null;
        if (!is_array($choices) || !is_array($sheet) || !is_int($spaceId) || !is_int($rulesRevision)) {
            return null;
        }

        return [$spaceId, $rulesRevision, $choices, $sheet, $npc->getActualVersion()];
    }

    /**
     * Срез ревизии участника.
     *
     * @param int $spaceId Мир.
     * @param int $rulesRevision Ревизия.
     *
     * @return CharacterRuleSlice Срез.
     *
     * @throws GameNotFoundException Если ревизии нет.
     * @throws GameInvalidException Если срез битый.
     */
    private function slice(int $spaceId, int $rulesRevision): CharacterRuleSlice
    {
        try {
            return $this->ruleSlices->get($spaceId, $rulesRevision);
        } catch (CharacterNotFoundException $exception) {
            throw new GameNotFoundException('Game battle sheet revision was not found', $exception);
        } catch (CharacterInvalidException $exception) {
            throw new GameInvalidException('Game battle sheet revision is invalid', $exception);
        }
    }

    /**
     * Текущее значение строки ресурса.
     *
     * @param array<string, mixed> $sheet Лист.
     * @param string $code Код ресурса.
     *
     * @return int|array{base: int, size: int}|null Значение или null, если строки нет.
     */
    private function current(array $sheet, string $code): int|array|null
    {
        $rows = $sheet['resources'] ?? null;
        if (!is_array($rows)) {
            return null;
        }

        foreach ($rows as $row) {
            if (!is_array($row) || ($row['ruleCode'] ?? null) !== $code) {
                continue;
            }

            $current = $row['current'] ?? null;
            if (is_int($current)) {
                return $current;
            }

            if (is_array($current) && is_int($current['base'] ?? null) && is_int($current['size'] ?? null)) {
                return ['base' => $current['base'], 'size' => $current['size']];
            }

            return null;
        }

        return null;
    }
}
