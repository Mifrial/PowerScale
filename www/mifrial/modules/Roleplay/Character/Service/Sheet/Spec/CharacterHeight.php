<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet\Spec;

use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceHeight;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\RaceSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Race\SpeciesSpec;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Рост персонажа: диапазон расы и выбранное значение.
 *
 * Диапазон ищется по цепочке вид → раса: ближайшее заданное значение
 * переопределяет предка. Без диапазона действует человеческое среднее.
 */
final class CharacterHeight
{
    // Средний рост, если ни вид, ни раса диапазон не задали.
    public const DEFAULT_BASE = 9;
    public const DEFAULT_SIZE = -3;

    /**
     * Диапазон роста расы.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param string|null $raceCode Код расы.
     *
     * @return RaceHeight Диапазон.
     */
    public function range(CharacterRuleSlice $slice, ?string $raceCode): RaceHeight
    {
        foreach ($this->chain($slice, $raceCode) as $rule) {
            $height = $this->spec($rule)?->getHeight();
            if ($height !== null) {
                return $height;
            }
        }

        $default = new DimensionalNumber(self::DEFAULT_BASE, self::DEFAULT_SIZE);

        return new RaceHeight($default, $default, $default);
    }

    /**
     * Выбранный рост или среднее расы.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param string|null $raceCode Код расы.
     * @param mixed $choice Сохранённый выбор `{base,size}` или null.
     *
     * @return DimensionalNumber Рост в ипари.
     */
    public function resolve(CharacterRuleSlice $slice, ?string $raceCode, mixed $choice): DimensionalNumber
    {
        $range = $this->range($slice, $raceCode);
        $value = $this->choice($choice);

        return $value === null ? $range->getAverage() : $range->clamp($value);
    }

    /**
     * Размерное число из сохранённого выбора.
     *
     * @param mixed $choice Значение `{base,size}` или DimensionalNumber.
     *
     * @return DimensionalNumber|null Число или null при чужой форме.
     */
    public function choice(mixed $choice): ?DimensionalNumber
    {
        if ($choice instanceof DimensionalNumber) {
            return $choice;
        }

        if (!is_array($choice)) {
            return null;
        }

        $base = $choice['base'] ?? null;
        $size = $choice['size'] ?? null;
        if (!is_int($base) || !is_int($size)) {
            return null;
        }

        return new DimensionalNumber($base, $size);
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
            $parent = $this->spec($rule)?->getParentRaceCode();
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
