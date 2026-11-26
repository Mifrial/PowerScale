<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterRuleSlices;

/**
 * Сравнение составов правил вариации и игры по code и телу, без записи в БД.
 */
final class GameBestiaryRuleCompatibility
{
    /**
     * Создаёт сравнение.
     *
     * @param ICharacterRuleSlices $ruleSlices Срезы правил персонажа.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacterRuleSlices $ruleSlices,
    ) {
    }

    /**
     * Загружает пару срезов для сравнения.
     *
     * @param int $sourceSpaceId Мир вариации.
     * @param int $sourceRevision Ревизия вариации.
     * @param int $targetSpaceId Мир игры.
     * @param int $targetRevision Ревизия игры.
     *
     * @return array{source: CharacterRuleSlice, target: CharacterRuleSlice} Пара срезов.
     */
    public function loadPair(
        int $sourceSpaceId,
        int $sourceRevision,
        int $targetSpaceId,
        int $targetRevision,
    ): array {
        return [
            'source' => $this->ruleSlices->get($sourceSpaceId, $sourceRevision),
            'target' => $this->ruleSlices->get($targetSpaceId, $targetRevision),
        ];
    }

    /**
     * Сравнивает живые правила двух срезов.
     *
     * @param CharacterRuleSlice $source Исходный срез.
     * @param CharacterRuleSlice $target Целевой срез.
     *
     * @return array<string, mixed> matchPercent, счётчики, коды и ruleItems.
     */
    public function compare(CharacterRuleSlice $source, CharacterRuleSlice $target): array
    {
        $sourceRules = $this->indexRules($source->getLiveRules());
        $targetRules = $this->indexRules($target->getLiveRules());
        $codes = array_unique([...array_keys($sourceRules), ...array_keys($targetRules)]);

        $changedCodes = [];
        $addedCodes = [];
        $removedCodes = [];
        $sameCount = 0;
        foreach ($codes as $code) {
            if (!isset($sourceRules[$code])) {
                $addedCodes[] = $code;
                continue;
            }

            if (!isset($targetRules[$code])) {
                $removedCodes[] = $code;
                continue;
            }

            if ($sourceRules[$code] === $targetRules[$code]) {
                $sameCount++;
                continue;
            }

            $changedCodes[] = $code;
        }

        $total = count($codes);

        return [
            'matchPercent' => $total === 0 ? 100 : (int) round(100 * $sameCount / $total),
            'sourceCount' => count($sourceRules),
            'targetCount' => count($targetRules),
            'commonCount' => $sameCount + count($changedCodes),
            'changedCodes' => $changedCodes,
            'addedCodes' => $addedCodes,
            'removedCodes' => $removedCodes,
            'ruleItems' => $this->ruleItems($source, $target, $changedCodes, $addedCodes, $removedCodes),
        ];
    }

    /**
     * Индексирует тело правила по code.
     *
     * @param array<int, CharacterResolvedRule> $rules Живые правила среза.
     *
     * @return array<string, array<string, mixed>> Тела по code.
     */
    private function indexRules(array $rules): array
    {
        $index = [];
        foreach ($rules as $rule) {
            $index[$rule->getCode()] = [
                'type' => $rule->getType(),
                'name' => $rule->getName(),
                'description' => $rule->getDescription(),
                'specDocument' => $rule->getSpecDocument(),
                'keywordCodes' => $rule->getKeywordCodes(),
                'mechanics' => $rule->getMechanics(),
                'contentStatus' => $rule->getContentStatus(),
            ];
        }

        return $index;
    }

    /**
     * Собирает подписи отличающихся правил.
     *
     * @param CharacterRuleSlice $source Исходный срез.
     * @param CharacterRuleSlice $target Целевой срез.
     * @param array<int, string> $changedCodes Изменённые code.
     * @param array<int, string> $addedCodes Добавленные code.
     * @param array<int, string> $removedCodes Снятые code.
     *
     * @return array<int, array<string, string>> Строки отчёта.
     */
    private function ruleItems(
        CharacterRuleSlice $source,
        CharacterRuleSlice $target,
        array $changedCodes,
        array $addedCodes,
        array $removedCodes,
    ): array {
        $items = [];
        $groups = ['changed' => $changedCodes, 'added' => $addedCodes, 'removed' => $removedCodes];
        foreach ($groups as $status => $codes) {
            foreach ($codes as $code) {
                $sourceRule = $source->findLive($code);
                $targetRule = $target->findLive($code);
                $items[] = [
                    'code' => $code,
                    'name' => $targetRule?->getName() ?? $sourceRule?->getName() ?? $code,
                    'status' => $status,
                    'sourceName' => $sourceRule?->getName() ?? $code,
                    'targetName' => $targetRule?->getName() ?? $code,
                ];
            }
        }

        return $items;
    }
}
