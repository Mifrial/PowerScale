<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet;

use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\CharacterValidation;
use Mifrial\Roleplay\Character\Dto\ResourceLimitBonus;
use Mifrial\Roleplay\Character\Dto\ResourceRow;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterSheets;
use Mifrial\Roleplay\Character\Service\CharacterSheetFormulaContext;
use Mifrial\Roleplay\Character\Service\Resource\CharacterResourceArithmetic;
use Mifrial\Roleplay\Character\Service\Resource\CharacterResourceGrantReader;
use Mifrial\Roleplay\Character\Service\Resource\CharacterResourceLimits;
use Mifrial\Roleplay\Character\Service\Resource\CharacterResourceStorage;
use Mifrial\Roleplay\Character\Service\Resource\ResourceLimitBonusSet;
use Mifrial\Roleplay\Character\Service\Save\CharacterChoiceAssembler;
use Mifrial\Roleplay\Character\Service\Save\CharacterItemInstances;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterAbilityGrantReader;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterBody;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDamageScopes;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDonorGrants;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterGrantParameters;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterRaceAbilityCodes;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterStateModifierGrants;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ResourceLimitModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ResourceLimitSetEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Service\FormulaEvaluations;
use Mifrial\Roleplay\Rule\Spec\StateEffects;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Полный пересчёт производных ключей sheet.
 */
final class CharacterSheetLive
{
    private readonly CharacterChoiceAssembler $choiceAssembler;

    private readonly CharacterItemInstances $itemInstances;

    private readonly CharacterLiveCharacteristics $characteristics;

    private readonly CharacterAbilityActivity $activity;

    private readonly CharacterResourceLimits $resourceLimits;

    private readonly CharacterResourceStorage $resourceStorage;

    private readonly CharacterResourceArithmetic $arithmetic;

    private readonly CharacterWeaponFamilyMastery $weaponFamilies;

    private readonly CharacterDerivedLevels $derivedLevels;

    private readonly CharacterSheetSourcePowers $sourcePowers;

    private readonly CharacterSheetItems $items;

    private readonly CharacterRuntimeStates $runtimeStates;

    private readonly CharacterStateModifierGrants $modifierGrants;

    private readonly StateEffectiveFields $stateFields;

    private readonly CharacterDamageScopes $damageScopes;

    private readonly CharacterBody $body;

    /**
     * Собирает части расчёта.
     *
     * @param ICharacterSheets $sheets Валидатор C4.
     *
     * @return void
     */
    public function __construct(
        private readonly ICharacterSheets $sheets,
    ) {
        $evaluations = new FormulaEvaluations();
        $donorGrants = new CharacterDonorGrants();
        $raceCodes = new CharacterRaceAbilityCodes();
        $equipped = new CharacterEquippedLive();
        $grantReader = new CharacterAbilityGrantReader($donorGrants, $raceCodes);
        $parameters = new CharacterGrantParameters($raceCodes);
        $senses = new CharacterLiveSenses($evaluations, $grantReader, $parameters);
        $stateDeltas = new CharacterStateDeltas();
        $this->choiceAssembler = new CharacterChoiceAssembler();
        $this->itemInstances = new CharacterItemInstances();
        $this->characteristics = new CharacterLiveCharacteristics(
            $evaluations,
            new CharacterLiveBases($grantReader, $parameters, $equipped),
            new CharacterLiveDeltas($evaluations, $grantReader, $parameters, $equipped, $stateDeltas),
            $senses,
            $equipped,
        );
        $this->activity = new CharacterAbilityActivity();
        $this->resourceLimits = new CharacterResourceLimits(
            $evaluations,
            new CharacterResourceGrantReader($donorGrants),
            new CharacterResourceArithmetic(),
        );
        $this->resourceStorage = new CharacterResourceStorage();
        $this->arithmetic = new CharacterResourceArithmetic();
        $this->weaponFamilies = new CharacterWeaponFamilyMastery($equipped);
        $this->derivedLevels = new CharacterDerivedLevels();
        $this->sourcePowers = new CharacterSheetSourcePowers(
            new CharacterSpellSourceBonus($evaluations),
        );
        $this->items = new CharacterSheetItems();
        $this->runtimeStates = new CharacterRuntimeStates();
        $this->modifierGrants = new CharacterStateModifierGrants($donorGrants, $raceCodes, $parameters);
        $this->stateFields = new StateEffectiveFields($evaluations, new StateFieldModifiers());
        $this->damageScopes = new CharacterDamageScopes(
            $evaluations,
            $grantReader,
            $parameters,
            $equipped,
        );
        $this->body = new CharacterBody();
    }

    /**
     * Дописывает живые характеристики, уровни и лимиты ресурсов.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $choices Документ choices.
     * @param array<string, mixed> $sheet Документ sheet.
     * @param array<int, array<string, mixed>> $runtimeSenses Временные чувства из игры.
     * @param array<int, array<string, mixed>> $runtimeStates Временные состояния цели из игры.
     *
     * @return array<string, mixed> Sheet.
     */
    public function compute(
        CharacterRuleSlice $slice,
        array $choices,
        array $sheet,
        array $runtimeSenses = [],
        array $runtimeStates = [],
    ): array {
        $choices = $this->itemInstances->preview($slice, $choices, false)['choices'];
        $sheet = $this->withRuntimeStates($sheet, $runtimeStates);
        $model = $this->model($choices);
        $validation = $this->sheets->validate($slice, $model);
        $chosen = $validation->getAbilityLevels();
        $requirementLevels = $this->withDerived($slice, $model, $chosen);
        [$sheet, $levels, $live] = $this->livePasses(
            $slice,
            $model,
            $validation,
            $sheet,
            $chosen,
            $requirementLevels,
            $runtimeSenses,
        );
        $sheet = $this->sourcePowers->apply($slice, $model, $sheet, $choices);
        $sheet = $this->items->apply($slice, $sheet, $choices);

        $sheet['senses'] = $this->characteristics->activeSenses(
            $slice,
            $model,
            $validation,
            $levels,
            $runtimeSenses,
            $this->stateRows($sheet),
        );
        $sheet['weaponFamilyMastery'] = $this->weaponFamilies->compute(
            $slice,
            $model,
            $live,
            (new CharacterSheetFormulaContext())->optional($sheet),
        );
        $sheet['racialAbilityCodes'] = $validation->getRacialAbilityCodes();
        $sheet['osSurchargeTotal'] = $validation->getOsSurchargeTotal();
        $sheet['equippedModifiers'] = $sheet['equippedModifiers'] ?? [];
        $sheet['coveredPaths'] = $validation->getCoveredPaths();
        $sheet['characteristicPurchases'] = $sheet['characteristicPurchases'] ?? [];
        $sheet['characteristicPurchaseOs'] = $sheet['characteristicPurchaseOs'] ?? 0;
        $sheet['active'] = $validation->isActive();
        if ($this->hasDeath($slice, $sheet)) {
            $sheet['dead'] = true;
        } else {
            unset($sheet['dead']);
        }

        $body = $this->body->resolve($slice, $model->getRaceCode(), $chosen, $choices['height'] ?? null);
        $sheet['height'] = ['base' => $body['height']->getBase(), 'size' => $body['height']->getSize()];
        $sheet['body'] = ['base' => CharacterBody::toSheet($body['base'])];
        if (isset($choices['money']) && is_int($choices['money'])) {
            $sheet['money'] = $choices['money'];
        }

        return $sheet;
    }

    /**
     * Есть ли в effective-строках состояние-маркер смерти.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return bool Признак смерти.
     */
    private function hasDeath(CharacterRuleSlice $slice, array $sheet): bool
    {
        $fields = $sheet['stateFields'] ?? null;
        if (!is_array($fields)) {
            return false;
        }

        foreach (array_keys($fields) as $code) {
            $rule = $slice->findLive((string) $code);
            $spec = $rule === null || $rule->isSpecBroken() ? null : $rule->getSpec();
            if ($spec instanceof StateSpec && $spec->isDeath()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Добавляет временные состояния цели в лист, не записывая их в хранилище.
     *
     * Хранимые строки не переписываются: временная строка добавляется
     * отдельной записью, а агрегация, подавление и упадок считаются в
     * `StateEffectiveFields`.
     *
     * @param array<string, mixed> $sheet Документ листа.
     * @param array<int, array<string, mixed>> $runtimeStates Временные состояния.
     *
     * @return array<string, mixed> Лист.
     */
    private function withRuntimeStates(array $sheet, array $runtimeStates): array
    {
        return $this->runtimeStates->append($sheet, $runtimeStates);
    }

    /**
     * Строки состояний листа.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<int, array<string, mixed>> Строки.
     */
    private function stateRows(array $sheet): array
    {
        return StateEffectiveFields::effectiveRows($sheet);
    }

    /**
     * Выборы из документа. Неполный документ — пустая раса.
     *
     * @param array<string, mixed> $choices Документ.
     *
     * @return CharacterChoices Выборы.
     */
    public function model(array $choices): CharacterChoices
    {
        return $this->choiceAssembler->assemble(
            is_string($choices['name'] ?? null) ? $choices['name'] : '',
            is_string($choices['raceCode'] ?? null) ? $choices['raceCode'] : '',
            is_array($choices['abilities'] ?? null) ? $choices['abilities'] : [],
            is_array($choices['inventory'] ?? null) ? $choices['inventory'] : [],
            is_array($choices['characteristicPurchases'] ?? null) ? $choices['characteristicPurchases'] : [],
            is_array($choices['customRules'] ?? null) ? $choices['customRules'] : [],
            is_bool($choices['active'] ?? null) ? $choices['active'] : null,
            is_array($choices['height'] ?? null) ? $choices['height'] : null,
        );
    }

    /**
     * Три прохода фиксированной точки по характеристикам и ресурсам.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterChoices $model Выборы.
     * @param CharacterValidation $validation Снимок C4.
     * @param array<string, mixed> $sheet Документ sheet.
     * @param array<string, int> $chosen Купленные уровни.
     * @param array<string, int> $requirementLevels Уровни с производными.
     * @param array<int, array<string, mixed>> $runtimeSenses Временные чувства из игры.
     *
     * @return array{0: array<string, mixed>, 1: array<string, int>, 2: array<string, CharacteristicNumber>}
     *         Sheet, уровни и живые характеристики.
     */
    private function livePasses(
        CharacterRuleSlice $slice,
        CharacterChoices $model,
        CharacterValidation $validation,
        array $sheet,
        array $chosen,
        array $requirementLevels,
        array $runtimeSenses = [],
    ): array {
        $levels = $requirementLevels;
        $live = [];
        $resourceLimits = [];
        for ($pass = 0; $pass < 3; $pass++) {
            $characteristics = $pass === 0
                ? $this->characteristics->bases($slice, $model, $validation, $levels)
                : $live;
            $context = new FormulaContext($characteristics, $levels);
            $sheet['stateFields'] = $this->stateFields->build(
                $slice,
                $sheet,
                $context,
                $this->modifierGrants->collect($slice, $model, $levels),
            );
            $sheet['damageScopes'] = $this->damageScopes->collect($slice, $model, $levels, $characteristics);
            $rows = $this->characteristics->compute(
                $slice,
                $model,
                $validation,
                $sheet,
                $levels,
                $runtimeSenses,
                $this->stateRows($sheet),
            );
            $live = $this->indexCharacteristics($rows);
            $levels = $this->withDerived(
                $slice,
                $model,
                $this->activity->effectiveLevels($slice, $model, $chosen, $live, $resourceLimits, $requirementLevels),
            );
            $resourceRows = $this->resources($slice, $validation, $model, $sheet, $live);
            $resourceLimits = $this->indexLimits($resourceRows);
            $sheet['characteristics'] = $rows;
            $sheet['resources'] = $this->resourceStorage->serializeRows($resourceRows);
            $sheet['abilityLevels'] = $levels;
        }

        return [$this->withScopedModifiers($slice, $sheet), $levels, $live];
    }

    /**
     * Добавляет в строки характеристик условные модификаторы для попапа.
     *
     * Значение и delta не меняются: записи идут только в `modifiers` с полем
     * `scope`, чтобы UI показал «Опционально» отдельно от постоянных вкладов.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<string, mixed> Лист.
     */
    private function withScopedModifiers(CharacterRuleSlice $slice, array $sheet): array
    {
        $scopes = $this->damageScopes->display($slice, $sheet);
        if ($scopes === []) {
            return $sheet;
        }

        $rows = is_array($sheet['characteristics'] ?? null) ? $sheet['characteristics'] : [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }

            $code = $row['characteristicCode'] ?? null;
            if (!is_string($code) || ($scopes[$code] ?? []) === []) {
                continue;
            }

            $modifiers = is_array($row['modifiers'] ?? null) ? $row['modifiers'] : [];
            foreach ($scopes[$code] as $entry) {
                $modifiers[] = [
                    'sourceRuleCode' => $entry['source'],
                    'delta' => $entry['delta'],
                    'scope' => $entry['scope'],
                ];
            }

            $row['modifiers'] = $modifiers;
            $rows[$index] = $row;
        }

        $sheet['characteristics'] = $rows;

        return $sheet;
    }

    /**
     * Поднимает уровни до производных по порогам опыта.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterChoices $model Выборы.
     * @param array<string, int> $levels Уровни.
     *
     * @return array<string, int> Уровни.
     */
    private function withDerived(CharacterRuleSlice $slice, CharacterChoices $model, array $levels): array
    {
        foreach ($this->derivedLevels->levels($slice, $model) as $code => $level) {
            $levels[$code] = max($levels[$code] ?? 0, $level);
        }

        return $levels;
    }

    /**
     * Строки ресурсов с живым контекстом и эффектами состояний.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacterValidation $validation Снимок.
     * @param CharacterChoices $model Выборы.
     * @param array<string, mixed> $sheet Sheet.
     * @param array<string, \Mifrial\Roleplay\Rule\Value\CharacteristicNumber> $live Характеристики.
     *
     * @return array<int, ResourceRow> Строки.
     */
    private function resources(
        CharacterRuleSlice $slice,
        CharacterValidation $validation,
        CharacterChoices $model,
        array $sheet,
        array $live,
    ): array {
        $previous = [];
        if (isset($sheet['resources']) && is_array($sheet['resources'])) {
            $previous = $this->resourceStorage->parseRows($sheet['resources'], $slice);
        }

        $rows = $this->resourceLimits->buildRows($slice, $validation, $model, $previous, $live);

        return $this->stateResourceLimits($slice, $sheet, $rows);
    }

    /**
     * Эффекты состояний на лимит ресурса.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Sheet.
     * @param array<int, ResourceRow> $rows Строки.
     *
     * @return array<int, ResourceRow> Строки.
     */
    private function stateResourceLimits(CharacterRuleSlice $slice, array $sheet, array $rows): array
    {
        $states = $this->stateRows($sheet);
        if ($states === []) {
            return $rows;
        }

        $next = [];
        foreach ($rows as $row) {
            $next[] = $this->stateRow($slice, $states, $row);
        }

        return $next;
    }

    /**
     * Эффекты состояний на одну строку ресурса.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<int, mixed> $states Строки состояний.
     * @param ResourceRow $row Строка.
     *
     * @return ResourceRow Строка.
     */
    private function stateRow(CharacterRuleSlice $slice, array $states, ResourceRow $row): ResourceRow
    {
        $base = $row->getBase();
        $bonuses = $row->getBonuses();
        foreach ($states as $state) {
            if (is_array($state) && ($state['suppressed'] ?? false) !== true) {
                $bonuses = $this->applyStateBonuses(
                    $slice,
                    $state,
                    $row->getRuleCode(),
                    $base,
                    $bonuses,
                );
            }
        }

        if ($base === null) {
            return $row;
        }

        $bonuses = ResourceLimitBonusSet::collapse($bonuses);
        $limit = $this->arithmetic->effective($base, $bonuses);
        $current = $this->arithmetic->clamp($row->getCurrent(), $limit);

        return new ResourceRow($row->getRuleCode(), $current, $base, $bonuses);
    }

    /**
     * Один эффект состояния на лимит.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $state Строка состояния.
     * @param string $resourceCode Ресурс.
     * @param int|DimensionalNumber|null $base База.
     * @param array<int, ResourceLimitBonus> $bonuses Вклады.
     *
     * @return array<int, ResourceLimitBonus> Вклады.
     */
    private function applyStateBonuses(
        CharacterRuleSlice $slice,
        array $state,
        string $resourceCode,
        int|DimensionalNumber|null $base,
        array $bonuses,
    ): array {
        $code = $state['stateRuleCode'] ?? null;
        $spec = is_string($code) ? $slice->findLive($code)?->getSpec() : null;
        if (!$spec instanceof StateSpec) {
            return $bonuses;
        }

        $units = is_int($state['value'] ?? null) ? $state['value'] : 1;
        foreach (StateEffects::active($spec, $state['parameters'] ?? []) as $effect) {
            if ($effect instanceof ResourceLimitSetEffect && $effect->getResourceCode() === $resourceCode) {
                $bonuses = [$this->setBonus($code, $base, $effect->getValue())];
            }

            if ($effect instanceof ResourceLimitModifyEffect && $effect->getResourceCode() === $resourceCode) {
                $delta = $effect->getAmount() * ($effect->isPerUnit() ? $units : 1);
                $bonuses[] = new ResourceLimitBonus($code, $delta);
            }
        }

        return $bonuses;
    }

    /**
     * Вклад, который приводит базу к абсолютному лимиту состояния.
     *
     * @param mixed $source Код состояния.
     * @param int|DimensionalNumber|null $base База.
     * @param int $value Новый лимит.
     *
     * @return ResourceLimitBonus Вклад.
     */
    private function setBonus(
        mixed $source,
        int|DimensionalNumber|null $base,
        int $value,
    ): ResourceLimitBonus {
        $code = is_string($source) ? $source : null;
        $from = is_int($base) ? $base : ($base instanceof DimensionalNumber ? $base->getBase() : 0);

        return new ResourceLimitBonus($code, $value - $from);
    }

    /**
     * Индекс живых характеристик.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return array<string, CharacteristicNumber> Код → значение.
     */
    private function indexCharacteristics(array $rows): array
    {
        $live = [];
        foreach ($rows as $row) {
            $code = $row['characteristicCode'] ?? null;
            $value = $row['value'] ?? null;
            $base = is_array($value) ? ($value['base'] ?? null) : null;
            $size = is_array($value) ? ($value['size'] ?? null) : null;
            if (!is_string($code) || !is_int($base) || !is_int($size)) {
                continue;
            }

            $live[$code] = new CharacteristicNumber($base, $size);
        }

        return $live;
    }

    /**
     * Индекс лимитов ресурсов.
     *
     * @param array<int, ResourceRow> $rows Строки.
     *
     * @return array<string, int|DimensionalNumber> Код → лимит.
     */
    private function indexLimits(array $rows): array
    {
        $limits = [];
        foreach ($rows as $row) {
            $base = $row->getBase();
            if ($base !== null) {
                $limits[$row->getRuleCode()] = $this->arithmetic->effective($base, $row->getBonuses());
            }
        }

        return $limits;
    }
}
