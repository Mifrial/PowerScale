<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Game\Dto\GameNpcRecord;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Repository\GameActiveSpellRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;

/**
 * NPC игры: индекс, допуск и лист после маски.
 */
final class GameNpcProjection
{
    /**
     * Создаёт чтение.
     *
     * @param GameNpcRepository $npcs Строки NPC.
     * @param GameNpcVisibility $visibility Маска секций.
     * @param GameProjectionAccess $access Доступ читателя.
     * @param GameNpcSheetRefresh $refresh Пересчёт листа.
     * @param ICharacterRuleSlices $ruleSlices Срезы ревизии.
     * @param ICharacterSheets $sheets Пересчёт с временными чувствами.
     * @param GameActiveSpellRepository $spells Поддерживаемые заклинания.
     * @param GameSpellEffect $effects Временные эффекты заклинаний.
     * @param GameActiveEffectStates $states Состояния цели из наложенных эффектов.
     *
     * @return void
     */
    public function __construct(
        private readonly GameNpcRepository $npcs,
        private readonly GameNpcVisibility $visibility,
        private readonly GameProjectionAccess $access,
        private readonly GameNpcSheetRefresh $refresh,
        private readonly ICharacterRuleSlices $ruleSlices,
        private readonly ICharacterSheets $sheets,
        private readonly GameActiveSpellRepository $spells,
        private readonly GameSpellEffect $effects,
        private readonly GameActiveEffectStates $states,
    ) {
    }

    /**
     * NPC игры по id.
     *
     * @param int $gameId Игра.
     *
     * @return array<int, GameNpcRecord> Строки.
     */
    public function index(int $gameId): array
    {
        $records = [];
        foreach ($this->npcs->getListByGame($gameId) as $record) {
            $records[$record->getId()] = $record;
        }

        return $records;
    }

    /**
     * Scope пускает к NPC.
     *
     * @param GameRecord $game Игра.
     * @param GameNpcRecord|null $record Строка или null.
     * @param int $actorUserId Актор.
     *
     * @return bool true, если NPC виден.
     */
    public function admitted(GameRecord $game, ?GameNpcRecord $record, int $actorUserId): bool
    {
        return $record instanceof GameNpcRecord && $this->access->npcAdmitted($game, $record, $actorUserId);
    }

    /**
     * NPC, которых scope пускает.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     *
     * @return list<array<string, mixed>> Записи.
     */
    public function briefs(GameRecord $game, int $actorUserId): array
    {
        $briefs = [];
        foreach ($this->index($game->getId()) as $record) {
            if ($this->admitted($game, $record, $actorUserId)) {
                $briefs[] = $this->brief($record);
            }
        }

        return $briefs;
    }

    /**
     * Краткая запись NPC.
     *
     * @param GameNpcRecord $record Строка.
     *
     * @return array<string, mixed> JSON.
     */
    public function brief(GameNpcRecord $record): array
    {
        return [
            'type' => 'npc',
            'id' => $record->getId(),
            'name' => $record->getName(),
            'actualVersion' => $record->getActualVersion(),
        ];
    }

    /**
     * Лист NPC после маски.
     *
     * @param GameRecord $game Игра.
     * @param int $actorUserId Актор.
     * @param array<int, GameNpcRecord> $npcs Строки NPC.
     * @param int $npcId NPC.
     *
     * @return array<string, mixed>|null Лист.
     */
    public function sheet(GameRecord $game, int $actorUserId, array $npcs, int $npcId): ?array
    {
        $record = $npcs[$npcId] ?? null;
        if (!$record instanceof GameNpcRecord || !$this->admitted($game, $record, $actorUserId)) {
            return null;
        }

        $version = $this->refresh->apply($record->getVersion());
        $version = $this->withRuntimeSenses($game, $record, $version);
        $version = $this->visibility->mask(
            $version,
            $record->getVisibility(),
            $this->access->leading($game, $actorUserId),
        );

        return $this->document($record, $version);
    }

    /**
     * Добавляет временные чувства кастера и состояния цели из игры.
     *
     * @param GameRecord $game Игра.
     * @param GameNpcRecord $record Строка NPC.
     * @param array<string, mixed> $version Версия после пересчёта.
     *
     * @return array<string, mixed> Версия.
     */
    private function withRuntimeSenses(GameRecord $game, GameNpcRecord $record, array $version): array
    {
        $choices = $version['choices'] ?? null;
        $sheet = $version['sheet'] ?? null;
        $spaceId = $version['spaceId'] ?? null;
        $revision = $version['rulesRevision'] ?? null;
        if (!is_array($choices) || !is_array($sheet) || !is_int($spaceId) || !is_int($revision)) {
            return $version;
        }

        $slice = $this->ruleSlices->get($spaceId, $revision);
        $spells = $this->spells->findForGameCaster($game->getId(), 'npc', $record->getId());
        $runtimeSenses = $this->effects->runtimeSenses(
            $slice,
            $spells,
            $sheet,
        );
        $runtimeStates = $this->states->rowsOf($game, 'npc', $record->getId());
        if ($runtimeSenses !== [] || $runtimeStates !== []) {
            $version['sheet'] = $this->sheets->compute($slice, $choices, $sheet, $runtimeSenses, $runtimeStates);
            $sheet = $version['sheet'];
        }

        $runtimeDefense = $this->effects->runtimeDefenses($slice, $spells, $sheet);
        if ($runtimeDefense !== []) {
            $version['sheet']['runtimeDefense'] = $runtimeDefense;
        }

        return $version;
    }

    /**
     * Лист NPC с миром на корне version.
     *
     * @param GameNpcRecord $record Строка.
     * @param array<string, mixed> $version После маски.
     *
     * @return array<string, mixed> JSON.
     */
    private function document(GameNpcRecord $record, array $version): array
    {
        $document = [
            'type' => 'npc',
            'id' => $record->getId(),
            'name' => $record->getName(),
            'actualVersion' => $record->getActualVersion(),
            'spaceId' => $version['spaceId'] ?? null,
            'rulesRevision' => $version['rulesRevision'] ?? null,
            'choices' => is_array($version['choices'] ?? null) ? $version['choices'] : [],
            'sheet' => is_array($version['sheet'] ?? null) ? $version['sheet'] : [],
        ];
        if (is_string($version['spaceCode'] ?? null)) {
            $document['spaceCode'] = $version['spaceCode'];
        }

        return $document;
    }
}
