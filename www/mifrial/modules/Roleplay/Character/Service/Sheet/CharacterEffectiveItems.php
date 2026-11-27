<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet;

use Mifrial\Roleplay\Character\Dto\CharacterAbilityChoice;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDonorGrants;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterRaceAbilityCodes;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\ItemModificationGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemModifierSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use Mifrial\Roleplay\Rule\Spec\ItemModifierOperations;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Эффективный предмет: база, модификаторы строки и гранты item_modification.
 */
final class CharacterEffectiveItems
{
    private readonly CharacterDonorGrants $grants;

    private readonly CharacterRaceAbilityCodes $raceCodes;

    /**
     * Создаёт резолвер.
     *
     * @return void
     */
    public function __construct()
    {
        $this->grants = new CharacterDonorGrants();
        $this->raceCodes = new CharacterRaceAbilityCodes();
    }

    /**
     * Эффективные предметы инвентаря.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterChoices $choices Выборы.
     * @param FormulaContext|null $context Контекст формулы.
     *
     * @return array<int, array{
     *     ruleCode: string,
     *     spec: ItemSpec,
     *     parameters: array<string, DimensionalNumber>,
     *     equipped: bool
     * }> Предметы.
     */
    public function forChoices(
        CharacterRuleSlice $slice,
        CharacterChoices $choices,
        ?FormulaContext $context = null,
    ): array {
        $abilities = $this->abilities($choices);
        $rows = [];
        foreach ($choices->getInventory() as $item) {
            $spec = $this->forItem(
                $slice,
                $choices->getRaceCode(),
                $abilities,
                $item->getRuleCode(),
                $item->getModifiers(),
                $context,
            );
            if ($spec === null) {
                continue;
            }

            $rows[] = [
                'ruleCode' => $item->getRuleCode(),
                'spec' => $spec,
                'parameters' => $item->getParameters(),
                'equipped' => $item->isEquipped(),
            ];
        }

        return $rows;
    }

    /**
     * Эффективный предмет одной строки.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string|null $raceCode Код расы.
     * @param array<int, array{ruleCode: string, level: int}> $abilities Способности.
     * @param string $itemCode Код предмета.
     * @param array<int, string> $modifierCodes Модификаторы строки.
     * @param FormulaContext|null $context Контекст формулы.
     *
     * @return ItemSpec|null Spec или null.
     */
    public function forItem(
        CharacterRuleSlice $slice,
        ?string $raceCode,
        array $abilities,
        string $itemCode,
        array $modifierCodes,
        ?FormulaContext $context = null,
    ): ?ItemSpec {
        $rule = $slice->findLive($itemCode);
        $spec = $rule?->getSpec();
        if ($rule === null || $rule->isSpecBroken() || !$spec instanceof ItemSpec) {
            return null;
        }

        $codes = array_values(array_unique([
            ...$modifierCodes,
            ...$this->modifierCodes($slice, $raceCode, $abilities, $itemCode),
        ]));
        $modifiers = [];
        foreach ($codes as $code) {
            $modifier = $this->modifier($slice, $code);
            if ($modifier !== null) {
                $modifiers[] = $modifier;
            }
        }

        return ItemModifierOperations::apply($spec, $modifiers, $rule->getKeywordCodes(), $context);
    }

    /**
     * Коды item_modification активных способностей для предмета.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string|null $raceCode Код расы.
     * @param array<int, array{ruleCode: string, level: int}> $abilities Способности.
     * @param string $itemCode Код предмета.
     *
     * @return array<int, string> Коды модификаторов.
     */
    public function modifierCodes(
        CharacterRuleSlice $slice,
        ?string $raceCode,
        array $abilities,
        string $itemCode,
    ): array {
        $levels = [];
        foreach ($abilities as $ability) {
            if ($ability['level'] < 1) {
                continue;
            }

            $levels[$ability['ruleCode']] = max($levels[$ability['ruleCode']] ?? 0, $ability['level']);
        }

        $codes = [];
        foreach ($levels as $code => $level) {
            $rule = $slice->findLive($code);
            if ($rule !== null) {
                $this->collect($codes, $this->grants->activeForLevel($rule, $code, $level), $itemCode);
            }
        }

        foreach ($this->raceCodes->getAutomaticCodes($slice, $raceCode) as $code) {
            if (isset($levels[$code])) {
                continue;
            }

            $rule = $slice->findLive($code);
            if ($rule !== null) {
                $this->collect($codes, $this->grants->getAll($rule, $code), $itemCode);
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Дописывает коды модификаторов из грантов.
     *
     * @param array<int, string> $codes Накопитель.
     * @param array<int, \Mifrial\Roleplay\Character\Dto\CharacterDonorGrant> $grants Гранты.
     * @param string $itemCode Код предмета.
     *
     * @return void
     */
    private function collect(array &$codes, array $grants, string $itemCode): void
    {
        foreach ($grants as $grant) {
            $body = $grant->getGrant();
            if ($body instanceof ItemModificationGrant && $body->getItemCode() === $itemCode) {
                $codes[] = $body->getModifierCode();
            }
        }
    }

    /**
     * Живой модификатор.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Код.
     *
     * @return ItemModifierSpec|null Spec или null.
     */
    private function modifier(CharacterRuleSlice $slice, string $code): ?ItemModifierSpec
    {
        $rule = $slice->findLive($code);
        $spec = $rule?->getSpec();

        return $rule !== null && !$rule->isSpecBroken() && $spec instanceof ItemModifierSpec ? $spec : null;
    }

    /**
     * Способности выборов в плоском виде.
     *
     * @param CharacterChoices $choices Выборы.
     *
     * @return array<int, array{ruleCode: string, level: int}> Способности.
     */
    private function abilities(CharacterChoices $choices): array
    {
        $rows = [];
        foreach ($choices->getAbilities() as $ability) {
            $rows[] = $this->ability($ability);
        }

        return $rows;
    }

    /**
     * Одна способность.
     *
     * @param CharacterAbilityChoice $ability Способность.
     *
     * @return array{ruleCode: string, level: int} Строка.
     */
    private function ability(CharacterAbilityChoice $ability): array
    {
        return ['ruleCode' => $ability->getRuleCode(), 'level' => $ability->getLevel()];
    }
}
