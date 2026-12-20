<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;
use Mifrial\Roleplay\Character\Interface\Service\ICharacters;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Repository\GameActiveSpellRepository;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;
use Mifrial\Roleplay\Game\Repository\GameNpcRepository;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use Throwable;

/**
 * Точные чувства фигуры из живого листа: статус, радиус, что раскрывает и форма.
 *
 * Учитываются гранты, временные чувства заклинаний и состояния; маска
 * видимости листа не применяется, она нужна только зрителю.
 */
final class GameSceneSenseResolver
{
    private const REVEALS = ['terrain', 'creatures', 'objects'];

    /**
     * Кэш на время запроса.
     *
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $cache = [];

    /**
     * Создаёт резолвер.
     *
     * @param ICharacters $characters Персонажи.
     * @param ICharacterRuleSlices $ruleSlices Срезы правил.
     * @param ICharacterSheets $sheets Пересчёт листа.
     * @param GameCharacterRepository $gameCharacters Строки персонажей игры.
     * @param GameNpcRepository $npcs NPC игры.
     * @param GameActiveSpellRepository $spells Активные заклинания.
     * @param GameSpellEffect $spellEffects Временные чувства заклинаний.
     * @param GameActiveEffectStates $states Состояния из длительных эффектов.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacters $characters,
        private readonly ICharacterRuleSlices $ruleSlices,
        private readonly ICharacterSheets $sheets,
        private readonly GameCharacterRepository $gameCharacters,
        private readonly GameNpcRepository $npcs,
        private readonly GameActiveSpellRepository $spells,
        private readonly GameSpellEffect $spellEffects,
        private readonly GameActiveEffectStates $states,
    ) {
    }

    /**
     * Точные чувства фигуры с положительным радиусом.
     *
     * @param int $gameId Игра.
     * @param GamePieceRecord $piece Фигура.
     *
     * @return array<int, array<string, mixed>> Чувства.
     */
    public function resolve(int $gameId, GamePieceRecord $piece): array
    {
        $key = $gameId . ':' . ($piece->getActorKind() ?? '') . ':' . ($piece->getActorId() ?? 0);
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        try {
            $sheet = $piece->getActorKind() === 'character'
                ? $this->characterSheet($gameId, $piece)
                : ($piece->getActorKind() === 'npc' ? $this->npcSheet($gameId, $piece) : []);
        } catch (Throwable) {
            $sheet = [];
        }

        $this->cache[$key] = $this->extract($sheet);

        return $this->cache[$key];
    }

    /**
     * Лист персонажа с временными чувствами и состояниями.
     *
     * @param int $gameId Игра.
     * @param GamePieceRecord $piece Фигура.
     *
     * @return array<string, mixed> Лист.
     */
    private function characterSheet(int $gameId, GamePieceRecord $piece): array
    {
        $actorId = $piece->getActorId();
        if ($actorId === null) {
            return [];
        }

        $row = null;
        foreach ($this->gameCharacters->getListByGame($gameId, null) as $candidate) {
            if ($candidate->getId() === $actorId) {
                $row = $candidate;
                break;
            }
        }

        if ($row === null) {
            return [];
        }

        $actual = $this->characters->get($row->getCharacterId());
        $slice = $this->ruleSlices->get($actual->getSpaceId(), $actual->getRulesRevision());
        $sheet = $actual->getSheet();
        $senses = $this->spellEffects->runtimeSenses(
            $slice,
            $this->spells->findForGameCaster($gameId, 'character', $row->getId()),
            $sheet,
        );
        $states = $this->states->rows(
            $gameId,
            $actual->getSpaceId(),
            $actual->getRulesRevision(),
            'character',
            $row->getId(),
        );

        return $this->sheets->compute($slice, $actual->getChoices(), $sheet, $senses, $states);
    }

    /**
     * Лист NPC с временными чувствами и состояниями.
     *
     * @param int $gameId Игра.
     * @param GamePieceRecord $piece Фигура.
     *
     * @return array<string, mixed> Лист.
     */
    private function npcSheet(int $gameId, GamePieceRecord $piece): array
    {
        $actorId = $piece->getActorId();
        if ($actorId === null) {
            return [];
        }

        $version = $this->npcs->getById($actorId)->getVersion();
        $sheet = is_array($version['sheet'] ?? null) ? $version['sheet'] : [];
        $spaceId = is_int($version['spaceId'] ?? null) ? $version['spaceId'] : null;
        $revision = is_int($version['rulesRevision'] ?? null) ? $version['rulesRevision'] : null;
        $choices = is_array($version['choices'] ?? null) ? $version['choices'] : [];
        if ($spaceId === null || $revision === null) {
            return $sheet;
        }

        $slice = $this->ruleSlices->get($spaceId, $revision);
        $senses = $this->spellEffects->runtimeSenses(
            $slice,
            $this->spells->findForGameCaster($gameId, 'npc', $actorId),
            $sheet,
        );
        $states = $this->states->rows($gameId, $spaceId, $revision, 'npc', $actorId);

        return $this->sheets->compute($slice, $choices, $sheet, $senses, $states);
    }

    /**
     * Отбирает точные чувства с положительной дистанцией.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<int, array<string, mixed>> Чувства.
     */
    private function extract(array $sheet): array
    {
        $rows = is_array($sheet['senses'] ?? null) ? $sheet['senses'] : [];
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['status'] ?? null) !== 'precise') {
                continue;
            }

            $source = $this->senseOf($row);
            if ($source !== null) {
                $result[] = $source;
            }
        }

        return $result;
    }

    /**
     * Одно чувство в форме для геометрии тумана.
     *
     * @param array<string, mixed> $row Строка чувства.
     *
     * @return array<string, mixed>|null Чувство или null.
     */
    private function senseOf(array $row): ?array
    {
        $radius = $row['radius'] ?? null;
        $reveals = $row['reveals'] ?? null;
        if (!is_array($radius) || !is_int($radius['base'] ?? null) || !is_int($radius['size'] ?? null)) {
            return null;
        }

        $ipari = (new DimensionalNumber($radius['base'], $radius['size']))->toInteger();
        $tokens = is_array($reveals)
            ? array_values(array_intersect($this->knownReveals(), array_filter($reveals, 'is_string')))
            : [];
        if ($ipari <= 0 || $tokens === []) {
            return null;
        }

        $coverage = is_array($row['coverage'] ?? null) ? $row['coverage'] : [];
        $shape = ($coverage['shape'] ?? 'circle') === 'sector' ? 'sector' : 'circle';
        $angle = $shape === 'sector' ? max(1, min(359, (int) ($coverage['angle'] ?? 180))) : 360;

        return [
            'radius' => $ipari,
            'reveals' => $tokens,
            'shape' => $shape,
            'angle' => $angle,
        ];
    }

    /**
     * Допустимые токены раскрытия.
     *
     * @return array<int, string> Токены.
     */
    private function knownReveals(): array
    {
        return self::REVEALS;
    }
}
