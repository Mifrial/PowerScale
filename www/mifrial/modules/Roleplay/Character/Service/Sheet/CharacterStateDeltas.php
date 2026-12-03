<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterCharacteristicFormula;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterScopeLabel;
use Mifrial\Roleplay\Rule\Dto\Spec\State\CharacteristicModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Spec\StateEffects;

/**
 * Дельты характеристик от эффектов состояний.
 */
final class CharacterStateDeltas
{
    /**
     * Эффекты состояний characteristic_modify.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Sheet.
     *
     * @return array<string, array<int, array{source: string, delta: int}>> Дельты.
     */
    public function compute(CharacterRuleSlice $slice, array $sheet): array
    {
        $raw = [];
        foreach (StateEffectiveFields::effectiveRows($sheet) as $row) {
            if (($row['suppressed'] ?? false) !== true) {
                $raw = $this->mergeState($raw, $slice, $row);
            }
        }

        return $raw;
    }

    /**
     * Дельты одного состояния.
     *
     * @param array<string, array<int, array{source: string, delta: int}>> $raw Сырые дельты.
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $row Строка состояния.
     *
     * @return array<string, array<int, array{source: string, delta: int}>> Сырые дельты.
     */
    private function mergeState(array $raw, CharacterRuleSlice $slice, array $row): array
    {
        $code = $row['stateRuleCode'] ?? null;
        if (!is_string($code)) {
            return $raw;
        }

        $spec = $slice->findLive($code)?->getSpec();
        if (!$spec instanceof StateSpec) {
            return $raw;
        }

        $units = $this->units($row);
        foreach (StateEffects::active($spec, $row['parameters'] ?? []) as $effect) {
            if ($effect instanceof CharacteristicModifyEffect && !$this->isScoped($effect)) {
                $raw = $this->applyEffect($raw, $slice, $effect, $code, $units);
            }
        }

        return $raw;
    }

    /**
     * Активные scoped-эффекты по типу урона.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Sheet.
     *
     * @return array<string, array<int, array{
     *     source: string,
     *     delta: int,
     *     codes: array<int, string>,
     *     groups: array<int, string>,
     *     scope: string
     * }>> Записи по коду характеристики.
     */
    public function scoped(CharacterRuleSlice $slice, array $sheet): array
    {
        $entries = [];
        foreach (StateEffectiveFields::effectiveRows($sheet) as $row) {
            if (($row['suppressed'] ?? false) === true) {
                continue;
            }

            $code = $row['stateRuleCode'] ?? null;
            if (!is_string($code)) {
                continue;
            }

            $spec = $slice->findLive($code)?->getSpec();
            if (!$spec instanceof StateSpec) {
                continue;
            }

            $units = $this->units($row);
            foreach (StateEffects::active($spec, $row['parameters'] ?? []) as $effect) {
                if (
                    !$effect instanceof CharacteristicModifyEffect
                    || ($effect->getDamageTypeCodes() === [] && $effect->getDamageTypeGroups() === [])
                ) {
                    continue;
                }

                $delta = $effect->getAmount() * ($effect->isPerUnit() ? $units : 1);
                $targets = CharacterCharacteristicFormula::targetCodes($slice, $effect->getCharacteristicCode());
                $scope = CharacterScopeLabel::damage(
                    $slice,
                    $effect->getDamageTypeCodes(),
                    $effect->getDamageTypeGroups(),
                );
                foreach ($targets as $target) {
                    $entries[$target][] = [
                        'source' => $code,
                        'delta' => $delta,
                        'codes' => $effect->getDamageTypeCodes(),
                        'groups' => $effect->getDamageTypeGroups(),
                        'scope' => $scope,
                    ];
                }
            }
        }

        return $entries;
    }

    /**
     * Эффект ограничен проверками, признаками или типами урона.
     *
     * @param CharacteristicModifyEffect $effect Эффект.
     *
     * @return bool Признак.
     */
    private function isScoped(CharacteristicModifyEffect $effect): bool
    {
        return $effect->getCheckCodes() !== []
            || $effect->getCheckKeywords() !== []
            || $effect->getDamageTypeCodes() !== []
            || $effect->getDamageTypeGroups() !== [];
    }

    /**
     * Раскладывает один эффект по кодам характеристики.
     *
     * @param array<string, array<int, array{source: string, delta: int}>> $raw Сырые дельты.
     * @param CharacterRuleSlice $slice Срез.
     * @param CharacteristicModifyEffect $effect Эффект.
     * @param string $code Код состояния.
     * @param int $units Единицы.
     *
     * @return array<string, array<int, array{source: string, delta: int}>> Сырые дельты.
     */
    private function applyEffect(
        array $raw,
        CharacterRuleSlice $slice,
        CharacteristicModifyEffect $effect,
        string $code,
        int $units,
    ): array {
        $delta = $effect->getAmount() * ($effect->isPerUnit() ? $units : 1);
        foreach (CharacterCharacteristicFormula::targetCodes($slice, $effect->getCharacteristicCode()) as $target) {
            $raw[$target][] = ['source' => $code, 'delta' => $delta];
        }

        return $raw;
    }

    /**
     * Единицы значения состояния.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return int Единицы.
     */
    private function units(array $row): int
    {
        return StateEffectiveFields::magnitude($row);
    }
}
