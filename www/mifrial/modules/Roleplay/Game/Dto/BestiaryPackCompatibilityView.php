<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

/**
 * Отчёт совместимости вариации пака с ревизией игры.
 */
final class BestiaryPackCompatibilityView
{
    /**
     * Собирает отчёт.
     *
     * @param int $gameSpaceId Мир игры.
     * @param string $gameSpaceCode Код мира игры.
     * @param int $gameRevision Ревизия игры.
     * @param int $variationSpaceId Мир вариации.
     * @param string $variationSpaceCode Код мира вариации.
     * @param int $variationRevision Ревизия вариации.
     * @param int $matchPercent Процент совпадения правил по телу.
     * @param int $sourceCount Число правил вариации.
     * @param int $targetCount Число правил игры.
     * @param int $commonCount Число общих code.
     * @param array<int, string> $changedCodes Изменённые code.
     * @param array<int, string> $addedCodes Добавленные code.
     * @param array<int, string> $removedCodes Снятые code.
     * @param array<int, BestiaryPackCompatibilityRuleView> $ruleItems Отличия правил.
     * @param int $total Всего существ.
     * @param int $unchanged Не изменится.
     * @param int $changed Изменится.
     * @param int $conflicted Конфликтных.
     * @param array<int, BestiaryPackCompatibilityCreatureView> $items Существа.
     * @param bool $truncated Список существ урезан.
     *
     * @return void
     */
    public function __construct(
        public readonly int $gameSpaceId,
        public readonly string $gameSpaceCode,
        public readonly int $gameRevision,
        public readonly int $variationSpaceId,
        public readonly string $variationSpaceCode,
        public readonly int $variationRevision,
        public readonly int $matchPercent,
        public readonly int $sourceCount,
        public readonly int $targetCount,
        public readonly int $commonCount,
        public readonly array $changedCodes,
        public readonly array $addedCodes,
        public readonly array $removedCodes,
        public readonly array $ruleItems,
        public readonly int $total,
        public readonly int $unchanged,
        public readonly int $changed,
        public readonly int $conflicted,
        public readonly array $items,
        public readonly bool $truncated,
    ) {
    }

    /**
     * JSON-вид отчёта.
     *
     * @return array<string, mixed> JSON.
     */
    public function toArray(): array
    {
        return [
            'gameSpaceId' => $this->gameSpaceId,
            'gameSpaceCode' => $this->gameSpaceCode,
            'gameRevision' => $this->gameRevision,
            'variationSpaceId' => $this->variationSpaceId,
            'variationSpaceCode' => $this->variationSpaceCode,
            'variationRevision' => $this->variationRevision,
            'matchPercent' => $this->matchPercent,
            'sourceCount' => $this->sourceCount,
            'targetCount' => $this->targetCount,
            'commonCount' => $this->commonCount,
            'changedCodes' => $this->changedCodes,
            'addedCodes' => $this->addedCodes,
            'removedCodes' => $this->removedCodes,
            'ruleItems' => array_map(static fn ($item): array => $item->toArray(), $this->ruleItems),
            'total' => $this->total,
            'unchanged' => $this->unchanged,
            'changed' => $this->changed,
            'conflicted' => $this->conflicted,
            'items' => array_map(static fn ($item): array => $item->toArray(), $this->items),
            'truncated' => $this->truncated,
        ];
    }
}
