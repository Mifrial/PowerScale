<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet;

use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterInventoryChoice;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Надетый предмет после модификаторов строки и грантов item_modification.
 */
final class CharacterEquippedLive
{
    private readonly CharacterEffectiveItems $items;

    /**
     * Создаёт чтение надетого.
     *
     * @param CharacterEffectiveItems|null $items Резолвер предметов.
     *
     * @return void
     */
    public function __construct(?CharacterEffectiveItems $items = null)
    {
        $this->items = $items ?? new CharacterEffectiveItems();
    }

    /**
     * Effective spec надетых строк.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterChoices $choices Выборы.
     * @param FormulaContext|null $context Контекст формулы или null.
     *
     * @return array<int, array{
     *     ruleCode: string,
     *     spec: ItemSpec,
     *     parameters: array<string, DimensionalNumber>
     * }> Предметы.
     */
    public function equipped(
        CharacterRuleSlice $slice,
        CharacterChoices $choices,
        ?FormulaContext $context = null,
    ): array {
        $rows = [];
        foreach ($this->items->forChoices($slice, $choices, $context) as $item) {
            if (!$item['equipped']) {
                continue;
            }

            $rows[] = [
                'ruleCode' => $item['ruleCode'],
                'spec' => $item['spec'],
                'parameters' => $item['parameters'],
            ];
        }

        return $rows;
    }

    /**
     * Надетые предметы и врождённые, даже если флаг надетости снят.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterChoices $choices Выборы.
     * @param FormulaContext|null $context Контекст формулы или null.
     *
     * @return array<int, array{
     *     ruleCode: string,
     *     spec: ItemSpec,
     *     parameters: array<string, DimensionalNumber>
     * }> Предметы.
     */
    public function equippedOrInnate(
        CharacterRuleSlice $slice,
        CharacterChoices $choices,
        ?FormulaContext $context = null,
    ): array {
        $rows = [];
        foreach ($this->items->forChoices($slice, $choices, $context) as $item) {
            if ($item['equipped'] || $item['spec']->isInnate()) {
                $rows[] = [
                    'ruleCode' => $item['ruleCode'],
                    'spec' => $item['spec'],
                    'parameters' => $item['parameters'],
                ];
            }
        }

        return $rows;
    }

    /**
     * Предмет одной строки.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterChoices $choices Выборы.
     * @param CharacterInventoryChoice $item Строка.
     * @param FormulaContext|null $context Контекст формулы или null.
     *
     * @return ItemSpec|null Spec или null.
     */
    public function of(
        CharacterRuleSlice $slice,
        CharacterChoices $choices,
        CharacterInventoryChoice $item,
        ?FormulaContext $context = null,
    ): ?ItemSpec {
        $abilities = [];
        foreach ($choices->getAbilities() as $ability) {
            $abilities[] = ['ruleCode' => $ability->getRuleCode(), 'level' => $ability->getLevel()];
        }

        return $this->items->forItem(
            $slice,
            $choices->getRaceCode(),
            $abilities,
            $item->getRuleCode(),
            $item->getModifiers(),
            $context,
        );
    }
}
