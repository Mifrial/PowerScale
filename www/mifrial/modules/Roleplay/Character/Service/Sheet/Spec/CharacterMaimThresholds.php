<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet\Spec;

use Mifrial\Roleplay\Character\Dto\CharacterDonorGrant;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\InjuryThresholdAdjustGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\MaimThresholds;

/**
 * Эффективные пороги увечья: база карточки `maim` плюс сдвиги активных способностей.
 *
 * Читает `sheet.abilityLevels`: в посчитанном листе там лежат и купленные,
 * и автоматические расовые способности, поэтому `choices` не нужны.
 */
final class CharacterMaimThresholds
{
    /**
     * Применяет сдвиги грантов к базовым порогам.
     *
     * @param CharacterRuleSlice $slice Срез правил.
     * @param array<string, mixed> $sheet Лист.
     * @param MaimThresholds $base Базовые пороги карточки `maim`.
     *
     * @return MaimThresholds Эффективные пороги.
     */
    public function resolve(CharacterRuleSlice $slice, array $sheet, MaimThresholds $base): MaimThresholds
    {
        $levels = $sheet['abilityLevels'] ?? null;
        if (!is_array($levels) || $levels === []) {
            return $base;
        }

        $donors = new CharacterDonorGrants();
        $deltas = [];
        foreach ($levels as $code => $level) {
            if (!is_string($code) || !is_int($level) || $level < 1) {
                continue;
            }

            $rule = $slice->findLive($code);
            if ($rule === null || $rule->isSpecBroken()) {
                continue;
            }

            foreach ($donors->activeForLevel($rule, $code, $level) as $donor) {
                $this->add($donor, $deltas);
            }
        }

        return $base->with($deltas);
    }

    /**
     * Складывает сдвиг гранта.
     *
     * @param CharacterDonorGrant $donor Грант донора.
     * @param array<string, int> $deltas Накопитель.
     *
     * @return void
     */
    private function add(CharacterDonorGrant $donor, array &$deltas): void
    {
        $grant = $donor->getGrant();
        if (!$grant instanceof InjuryThresholdAdjustGrant) {
            return;
        }

        $threshold = $grant->getThreshold();
        $deltas[$threshold] = ($deltas[$threshold] ?? 0) + $grant->getAmount();
    }
}
