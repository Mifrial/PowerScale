<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

use Mifrial\Roleplay\Character\Dto\CharacterCombatLayer;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\StateEffectiveFields;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DefenseEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DefenseSlotEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ResistanceEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Spec\StateEffects;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Слои защиты и сопротивления из состояний листа.
 */
final class CharacterCombatStateLayers
{
    /**
     * Слои активных эффектов состояний.
     *
     * @param CharacterRuleSlice $slice Ревизия.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<int, CharacterCombatLayer> Слои.
     */
    public function collect(CharacterRuleSlice $slice, array $sheet): array
    {
        $layers = [];
        foreach ($this->active($slice, $sheet) as [$effect, $units]) {
            if ($effect instanceof ResistanceEffect) {
                $layers[] = new CharacterCombatLayer(
                    'resistance',
                    $this->value($effect->getValue(), $units, $effect->isPerUnit()),
                    null,
                    $effect->getSourceCode(),
                    $effect->getDamageTypeCode(),
                    $effect->isProtectsInternal(),
                );
            } elseif ($effect instanceof DefenseEffect) {
                $layers[] = new CharacterCombatLayer(
                    'defense',
                    $this->value($effect->getValue(), $units, $effect->isPerUnit()),
                    $effect->getDurability(),
                    $effect->getSourceCode(),
                    null,
                    $effect->isProtectsInternal(),
                );
            }
        }

        return $layers;
    }

    /**
     * Слоты защиты, которые состояния добавляют предметам листа.
     *
     * @param CharacterRuleSlice $slice Ревизия.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<int, array{
     *     targetItemCode: string,
     *     value: DimensionalNumber,
     *     durability: int|null,
     *     sourceCode: string,
     *     protectsInternal: bool
     * }> Слоты.
     */
    public function itemSlots(CharacterRuleSlice $slice, array $sheet): array
    {
        $slots = [];
        foreach ($this->active($slice, $sheet) as [$effect, $units]) {
            if (!$effect instanceof DefenseSlotEffect) {
                continue;
            }

            $slots[] = [
                'targetItemCode' => $effect->getTargetItemCode(),
                'value' => $this->value($effect->getValue(), $units, $effect->isPerUnit()),
                'durability' => $effect->getDurability(),
                'sourceCode' => $effect->getSourceCode(),
                'protectsInternal' => $effect->isProtectsInternal(),
            ];
        }

        return $slots;
    }

    /**
     * Активные эффекты строк листа с единицами состояния.
     *
     * @param CharacterRuleSlice $slice Ревизия.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<int, array{0: StateEffect, 1: DimensionalNumber}> Пары эффект/единицы.
     */
    private function active(CharacterRuleSlice $slice, array $sheet): array
    {
        $active = [];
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

            $units = new DimensionalNumber(StateEffectiveFields::magnitude($row), 0);
            foreach (StateEffects::active($spec, $row['parameters'] ?? []) as $effect) {
                $active[] = [$effect, $units];
            }
        }

        return $active;
    }

    /**
     * Значение слоя с учётом `per_unit`.
     *
     * @param DimensionalNumber $value Величина эффекта.
     * @param DimensionalNumber $units Единицы состояния.
     * @param bool $perUnit На единицу.
     *
     * @return DimensionalNumber Значение.
     */
    private function value(DimensionalNumber $value, DimensionalNumber $units, bool $perUnit): DimensionalNumber
    {
        return $perUnit ? $value->multiply($units) : $value;
    }
}
