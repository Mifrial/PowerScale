<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Exception\CharacterConflictException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterActualMutations;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Game\Dto\GameProcessRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameEconomyConflictException;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Exception\GameNotFoundException;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * Снимает `close_state_codes` с листа актора при закрытии процесса.
 */
final class GameProcessCleanup
{
    /**
     * Создаёт снятие.
     *
     * @param ICharacterRuleSlices $slices Срез правил.
     * @param ICharacters $characters Листы персонажей.
     * @param ICharacterActualMutations $mutations Запись листа персонажа.
     * @param GameNpcRepository $npcs NPC.
     * @param GameProcessRules $rules Правила процесса.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacterRuleSlices $slices,
        private readonly ICharacters $characters,
        private readonly ICharacterActualMutations $mutations,
        private readonly GameNpcRepository $npcs,
        private readonly GameProcessRules $rules,
    ) {
    }

    /**
     * Снимает состояния процесса с листа участника.
     *
     * Идемпотентен: нет строк — null. При конфликте версии перечитывает лист
     * и повторяет один раз. Листа уже нет — снимать нечего.
     *
     * @param GameRecord $game Игра.
     * @param GameProcessRecord $row Закрываемая строка.
     *
     * @return int|null Версия листа после записи или null.
     *
     * @throws GameInvalidException Если карточка процесса битая.
     * @throws GameEconomyConflictException Если версия NPC не сошлась дважды.
     * @throws CharacterConflictException Если версия персонажа не сошлась дважды.
     */
    public function clean(GameRecord $game, GameProcessRecord $row): ?int
    {
        $processRuleCode = $row->getProcessRuleCode();
        if ($processRuleCode === null) {
            return null;
        }

        $slice = $this->slices->get($game->getSpaceId(), $game->getRulesRevision());
        $codes = $this->rules->spec($slice, $processRuleCode)->getCloseStateCodes();
        if ($codes === []) {
            return null;
        }

        try {
            return $this->write($game, $row, $codes);
        } catch (CharacterConflictException | GameEconomyConflictException) {
            return $this->retry($game, $row, $codes);
        } catch (CharacterNotFoundException | GameNotFoundException) {
            return null;
        }
    }

    /**
     * Повтор после конфликта версии с перечитыванием листа.
     *
     * @param GameRecord $game Игра.
     * @param GameProcessRecord $row Строка процесса.
     * @param array<int, string> $codes Коды состояний.
     *
     * @return int|null Версия листа или null.
     *
     * @throws CharacterConflictException Если версия персонажа снова другая.
     * @throws GameEconomyConflictException Если версия NPC снова другая.
     */
    private function retry(GameRecord $game, GameProcessRecord $row, array $codes): ?int
    {
        try {
            return $this->write($game, $row, $codes);
        } catch (CharacterNotFoundException | GameNotFoundException) {
            return null;
        }
    }

    /**
     * Одна попытка записи.
     *
     * @param GameRecord $game Игра.
     * @param GameProcessRecord $row Строка процесса.
     * @param array<int, string> $codes Коды состояний.
     *
     * @return int|null Версия листа или null.
     *
     * @throws CharacterConflictException Если версия персонажа другая.
     * @throws CharacterNotFoundException Если персонажа нет.
     * @throws GameEconomyConflictException Если версия NPC другая.
     * @throws GameNotFoundException Если NPC нет.
     * @throws GameInvalidException Если участник чужой или лист битый.
     */
    private function write(GameRecord $game, GameProcessRecord $row, array $codes): ?int
    {
        $kind = $row->getParticipantType();
        $id = $row->getParticipantId();
        if ($kind === 'character') {
            $record = $this->characters->get($id);
            $operations = $this->operations($record->getSheet(), $codes);
            if ($operations === []) {
                return null;
            }

            return $this->mutations->apply($id, $record->getActualVersion(), $operations)->getActualVersion();
        }

        if ($kind !== 'npc') {
            throw new GameInvalidException('Game process participant is invalid');
        }

        $npc = $this->npcs->getById($id);
        if ($npc->getGameId() !== $game->getId()) {
            return null;
        }

        $document = $npc->getVersion();
        $sheet = $document['sheet'] ?? null;
        $choices = $document['choices'] ?? null;
        $spaceId = $document['spaceId'] ?? null;
        $revision = $document['rulesRevision'] ?? null;
        if (!is_array($sheet) || !is_array($choices) || !is_int($spaceId) || !is_int($revision)) {
            return null;
        }

        $operations = $this->operations($sheet, $codes);
        if ($operations === []) {
            return null;
        }

        $patched = $this->mutations->applyToDocument($spaceId, $revision, $choices, $sheet, $operations);
        $document['choices'] = $patched['choices'];
        $document['sheet'] = $patched['sheet'];

        return $this->npcs->replaceVersion($id, $document, $npc->getActualVersion())->getActualVersion();
    }

    /**
     * removeState для строк перечисленных кодов.
     *
     * @param array<string, mixed> $sheet Лист.
     * @param array<int, string> $codes Коды состояний.
     *
     * @return list<array<string, mixed>> Операции.
     */
    private function operations(array $sheet, array $codes): array
    {
        $states = $sheet['states'] ?? null;
        if (!is_array($states)) {
            return [];
        }

        $operations = [];
        foreach ($states as $row) {
            $code = is_array($row) ? ($row['stateRuleCode'] ?? null) : null;
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            if (is_string($code) && in_array($code, $codes, true) && is_int($id)) {
                $operations[] = ['kind' => 'removeState', 'id' => $id];
            }
        }

        return $operations;
    }
}
