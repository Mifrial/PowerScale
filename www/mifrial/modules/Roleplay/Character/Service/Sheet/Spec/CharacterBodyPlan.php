<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet\Spec;

use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\BodyBaseSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\BodyPlanSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\SpeciesSpec;

/**
 * Шаблон тела расы: цепочка вид → раса, отклонения и готовые части тела.
 */
final class CharacterBodyPlan
{
    /**
     * Базовый шаблон, если ни вид, ни раса его не задали.
     */
    public const DEFAULT_PLAN = 'humanoid';

    /**
     * Префикс донора строк инвентаря, выданных шаблоном.
     */
    public const DONOR_PREFIX = 'body-plan:';

    /**
     * Доноры прежних авто-черт: строки принимаются шаблоном.
     */
    public const LEGACY_DONORS = ['natural-skin', 'humanoid-body'];

    /**
     * Эффективный шаблон тела расы.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param string|null $raceCode Код расы.
     *
     * @return array{
     *     code: string|null,
     *     donor: string|null,
     *     items: array<int, array{itemCode: string, quantity: int}>,
     *     base: BodyBaseSpec
     * } Код шаблона, донор строк, части тела и база.
     */
    public function resolve(CharacterRuleSlice $slice, ?string $raceCode): array
    {
        $chain = $this->chain($slice, $raceCode);
        if ($chain === []) {
            return ['code' => null, 'donor' => null, 'items' => [], 'base' => BodyBaseSpec::humanoid()];
        }

        $planCode = $this->planCode($chain);
        if ($planCode === null) {
            return ['code' => null, 'donor' => null, 'items' => [], 'base' => BodyBaseSpec::humanoid()];
        }

        $plan = $slice->findLive($planCode);
        $spec = $plan?->getSpec();
        if ($plan === null || $plan->isSpecBroken() || !$spec instanceof BodyPlanSpec) {
            return [
                'code' => $planCode,
                'donor' => self::donor($planCode),
                'items' => [],
                'base' => BodyBaseSpec::humanoid(),
            ];
        }

        $items = [];
        foreach ($spec->getItems() as $item) {
            if ($item->getQuantity() > 0) {
                $items[$item->getItemCode()] = $item->getQuantity();
            }
        }

        foreach (array_reverse($chain) as $rule) {
            $raceSpec = $this->spec($rule);
            if ($raceSpec === null) {
                continue;
            }

            foreach ($raceSpec->getBodyItemOverrides() as $override) {
                $code = $override->getItemCode();
                if ($code === '') {
                    continue;
                }

                if ($override->getQuantity() <= 0) {
                    unset($items[$code]);
                    continue;
                }

                $items[$code] = $override->getQuantity();
            }
        }

        $rows = [];
        foreach ($items as $code => $quantity) {
            $item = $slice->findLive($code);
            $itemSpec = $item?->getSpec();
            if ($item === null || $item->isSpecBroken() || !$itemSpec instanceof ItemSpec || !$itemSpec->isInnate()) {
                continue;
            }

            $rows[] = ['itemCode' => $code, 'quantity' => $quantity];
        }

        return [
            'code' => $planCode,
            'donor' => self::donor($planCode),
            'items' => $rows,
            'base' => $spec->getBase(),
        ];
    }

    /**
     * Донор шаблона.
     *
     * @param string $planCode Код шаблона.
     *
     * @return string `body-plan:<code>`.
     */
    public static function donor(string $planCode): string
    {
        return self::DONOR_PREFIX . $planCode;
    }

    /**
     * Донор строки относится к шаблону тела или прежней авто-черте.
     *
     * @param string $donor Код донора.
     *
     * @return bool true, если строкой управляет шаблон.
     */
    public static function isBodyDonor(string $donor): bool
    {
        return str_starts_with($donor, self::DONOR_PREFIX)
            || in_array($donor, self::LEGACY_DONORS, true);
    }

    /**
     * Код шаблона: ближайшее явное значение, иначе базовый.
     *
     * @param array<int, CharacterResolvedRule> $chain Ближний → корень.
     *
     * @return string|null Код или null при отключении.
     */
    private function planCode(array $chain): ?string
    {
        foreach ($chain as $rule) {
            $spec = $this->spec($rule);
            if ($spec === null || !$spec->isBodyPlanSpecified()) {
                continue;
            }

            return $spec->getBodyPlanCode();
        }

        return self::DEFAULT_PLAN;
    }

    /**
     * Цепочка расы и предков-видов.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string|null $raceCode Код расы.
     *
     * @return array<int, CharacterResolvedRule> Ближний → корень.
     */
    private function chain(CharacterRuleSlice $slice, ?string $raceCode): array
    {
        if ($raceCode === null || $raceCode === '') {
            return [];
        }

        $chain = [];
        $seen = [];
        $code = $raceCode;
        while ($code !== '' && !isset($seen[$code])) {
            $seen[$code] = true;
            $rule = $slice->findLive($code);
            if ($rule === null || !in_array($rule->getType(), ['race', 'species'], true)) {
                break;
            }

            $chain[] = $rule;
            $spec = $this->spec($rule);
            $parent = $spec?->getParentRaceCode();
            $code = is_string($parent) ? $parent : '';
        }

        return $chain;
    }

    /**
     * Spec расы или вида.
     *
     * @param CharacterResolvedRule $rule Правило.
     *
     * @return RaceSpec|SpeciesSpec|null Spec или null.
     */
    private function spec(CharacterResolvedRule $rule): RaceSpec|SpeciesSpec|null
    {
        if ($rule->isSpecBroken()) {
            return null;
        }

        $spec = $rule->getSpec();

        return $spec instanceof RaceSpec || $spec instanceof SpeciesSpec ? $spec : null;
    }
}
