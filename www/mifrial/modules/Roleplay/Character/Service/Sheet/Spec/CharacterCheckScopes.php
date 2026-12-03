<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet\Spec;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Service\Sheet\StateEffectiveFields;
use Mifrial\Roleplay\Rule\Dto\Spec\CharacteristicSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\State\CharacteristicModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\CheckAdvantageEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Service\SourceDeltas;
use Mifrial\Roleplay\Rule\Spec\StateEffects;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Scoped-эффекты состояний для проверок.
 *
 * Единственный PHP-матчер `check_advantage`: `GameCheckRoll` только
 * превращает записи в `RollAdvantage`. Строки читаются строго через
 * `StateEffectiveFields::effectiveRows`, поэтому `suppressed` пропускается,
 * `derived` участвует, `per_unit` берёт эффективную величину.
 */
final class CharacterCheckScopes
{
    /**
     * Код источника «внешность». Подпись отличается от состояния.
     */
    private const SOURCE_APPEARANCE = 'appearance';

    /**
     * Преимущества и помехи состояний.
     *
     * Эффект без `check_codes` и `characteristic_codes` действует на все
     * проверки, включая попадание. Эффект с кодами попадает в попадание
     * только при `includes_hit`. `check_codes` и `characteristic_codes`
     * объединяются по OR; характеристика матчится по коду или его
     * производной `formula` min/max.
     *
     * Схлопывание по источнику делает механика броска: записи отдаются как
     * есть, чтобы лучший плюс и худший минус одного источника сработали
     * вместе.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, mixed> $sheet Лист.
     * @param string|null $checkCode Проверка или null.
     * @param string|null $characteristicCode Характеристика броска или null.
     * @param bool $hit Попадание.
     *
     * @return array<int, array{source_code: string, source_label: string, delta: int}> Записи.
     */
    public function advantages(
        CharacterRuleSlice $slice,
        array $sheet,
        ?string $checkCode,
        ?string $characteristicCode,
        bool $hit,
    ): array {
        $entries = [];
        foreach (StateEffectiveFields::effectiveRows($sheet) as $row) {
            if (($row['suppressed'] ?? false) === true) {
                continue;
            }

            $code = $row['stateRuleCode'] ?? null;
            if (!is_string($code)) {
                continue;
            }

            $rule = $slice->findLive($code);
            $spec = $rule?->getSpec();
            if (!$spec instanceof StateSpec) {
                continue;
            }

            $magnitude = StateEffectiveFields::magnitude($row);
            foreach (StateEffects::active($spec, $row['parameters'] ?? []) as $effect) {
                if (
                    !$effect instanceof CheckAdvantageEffect
                    || !$this->matches($slice, $effect, $checkCode, $characteristicCode, $hit)
                ) {
                    continue;
                }

                $delta = $this->delta($effect, $magnitude);
                if ($delta === 0) {
                    continue;
                }

                $sourceCode = $effect->getSourceCode() ?? $code;
                $entries[] = [
                    'source_code' => $sourceCode,
                    'source_label' => $this->label($sourceCode, $rule->getName()),
                    'delta' => $delta,
                ];
            }
        }

        return $entries;
    }

    /**
     * Scoped-дельты характеристик от состояний для проверки.
     *
     * Эффект входит, если его `check_codes` содержит код проверки или
     * `check_keywords` пересекается с признаками проверки (OR); плоские
     * эффекты без обоих списков уже посчитаны в листе. Дельта ложится
     * на `characteristic_code` эффекта и операнды его формулы.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, mixed> $sheet Лист.
     * @param string|null $checkCode Код проверки или null.
     *
     * @return array<string, array<int, array{source: string|null, delta: int}>> Дельты по коду.
     *
     * @throws CharacterInvalidException Если проекция состояний битая.
     */
    public function characteristicDeltas(CharacterRuleSlice $slice, array $sheet, ?string $checkCode): array
    {
        if ($checkCode === null || $checkCode === '') {
            return [];
        }

        $keywords = $slice->findLive($checkCode)?->getKeywordCodes() ?? [];
        $raw = [];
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

            $magnitude = StateEffectiveFields::magnitude($row);
            foreach (StateEffects::active($spec, $row['parameters'] ?? []) as $effect) {
                if (
                    !$effect instanceof CharacteristicModifyEffect
                    || !$this->matchesCharacteristic($effect, $checkCode, $keywords)
                ) {
                    continue;
                }

                $delta = $effect->getAmount() * ($effect->isPerUnit() ? $magnitude : 1);
                if ($delta === 0) {
                    continue;
                }

                foreach (
                    CharacterCharacteristicFormula::targetCodes($slice, $effect->getCharacteristicCode()) as $target
                ) {
                    $raw[$target][] = ['source' => $code, 'delta' => $delta];
                }
            }
        }

        $deltas = [];
        foreach ($raw as $target => $rows) {
            $collapsed = SourceDeltas::collapse($rows);
            if ($collapsed !== []) {
                $deltas[$target] = $collapsed;
            }
        }

        return $deltas;
    }

    /**
     * Значение характеристики проверки с scoped-дельтами.
     *
     * Дельта ложится на базу листа и операнды формулы; производная
     * пересчитывается через min/max. Агрегаты не пересчитываются.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, mixed> $sheet Лист.
     * @param string $characteristicCode Код характеристики проверки.
     * @param array<string, array<int, array{source: string|null, delta: int}>> $deltas Дельты.
     *
     * @return DimensionalNumber|null Значение или null, если характеристики нет.
     *
     * @throws CharacterInvalidException Если строки характеристик битые.
     */
    public function characteristicValue(
        CharacterRuleSlice $slice,
        array $sheet,
        string $characteristicCode,
        array $deltas,
    ): ?DimensionalNumber {
        $values = $this->characteristicValues($sheet);
        foreach ($deltas as $code => $rows) {
            $current = $values[$code] ?? null;
            if (!$current instanceof CharacteristicNumber) {
                continue;
            }

            foreach ($rows as $row) {
                $current = $current->modify($row['delta']);
            }

            $values[$code] = $current;
        }

        return $this->resolvedValue($slice, $values, $characteristicCode, []);
    }

    /**
     * Значения характеристик из строк листа.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<string, CharacteristicNumber> Код → значение.
     *
     * @throws CharacterInvalidException Если строки битые.
     */
    private function characteristicValues(array $sheet): array
    {
        $rows = $sheet['characteristics'] ?? [];
        if (!is_array($rows)) {
            throw new CharacterInvalidException('Character characteristics are invalid');
        }

        $values = [];
        foreach ($rows as $row) {
            $code = is_array($row) ? ($row['characteristicCode'] ?? null) : null;
            $value = is_array($row) ? ($row['value'] ?? null) : null;
            if (
                !is_string($code)
                || !is_array($value)
                || !is_int($value['base'] ?? null)
                || !is_int($value['size'] ?? null)
            ) {
                throw new CharacterInvalidException('Character characteristics are invalid');
            }

            $values[$code] = new CharacteristicNumber($value['base'], $value['size']);
        }

        return $values;
    }

    /**
     * Значение характеристики с пересчётом min/max формулы.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, CharacteristicNumber> $values Значения.
     * @param string $code Код.
     * @param array<string, true> $seen Уже пройденные коды.
     *
     * @return DimensionalNumber|null Значение.
     */
    private function resolvedValue(
        CharacterRuleSlice $slice,
        array $values,
        string $code,
        array $seen,
    ): ?DimensionalNumber {
        if (isset($seen[$code])) {
            return $values[$code] ?? null;
        }

        $seen[$code] = true;
        $spec = $slice->findLive($code)?->getSpec();
        $formula = $spec instanceof CharacteristicSpec ? $spec->getFormula() : null;
        $group = $spec instanceof CharacteristicSpec ? $spec->getGroup() : null;
        if (!is_string($formula)) {
            return $values[$code] ?? null;
        }

        $parsed = CharacterCharacteristicFormula::parse($formula);
        if ($parsed !== null) {
            $picked = null;
            foreach ($parsed['codes'] as $operand) {
                $value = $this->resolvedValue($slice, $values, $operand, $seen);
                if ($value instanceof DimensionalNumber) {
                    $picked = $this->better($value, $picked, $parsed['max']);
                }
            }

            if ($picked instanceof DimensionalNumber) {
                $values[$code] = $picked;
            }

            return $values[$code] ?? null;
        }

        if (($formula === 'min' || $formula === 'max') && $group !== null) {
            $picked = null;
            foreach ($slice->getLiveRules() as $rule) {
                $ruleSpec = $rule->getSpec();
                if (!$ruleSpec instanceof CharacteristicSpec || $ruleSpec->getGroup() !== $group) {
                    continue;
                }

                $value = $this->resolvedValue($slice, $values, $rule->getCode(), $seen);
                if ($value instanceof DimensionalNumber) {
                    $picked = $this->better($value, $picked, $formula === 'max');
                }
            }

            if ($picked instanceof DimensionalNumber) {
                $values[$code] = $picked;
            }
        }

        return $values[$code] ?? null;
    }

    /**
     * Строго ли левое число выгоднее правого.
     *
     * @param DimensionalNumber $left Левое.
     * @param DimensionalNumber|null $right Правое или null.
     * @param bool $max true — максимум.
     *
     * @return DimensionalNumber Выбранное.
     */
    private function better(DimensionalNumber $left, ?DimensionalNumber $right, bool $max): DimensionalNumber
    {
        if (!$right instanceof DimensionalNumber) {
            return $left;
        }

        $compare = $left->compare($right);

        return ($max ? $compare > 0 : $compare < 0) ? $left : $right;
    }

    /**
     * Эффект относится к этому броску.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param CheckAdvantageEffect $effect Эффект.
     * @param string|null $checkCode Проверка.
     * @param string|null $characteristicCode Характеристика.
     * @param bool $hit Попадание.
     *
     * @return bool true, если эффект входит в бросок.
     */
    private function matches(
        CharacterRuleSlice $slice,
        CheckAdvantageEffect $effect,
        ?string $checkCode,
        ?string $characteristicCode,
        bool $hit,
    ): bool {
        $checks = $effect->getCheckCodes();
        $characteristics = $effect->getCharacteristicCodes();
        if ($checks === [] && $characteristics === []) {
            return true;
        }

        if ($hit) {
            return $effect->isIncludesHit();
        }

        if ($checkCode !== null && in_array($checkCode, $checks, true)) {
            return true;
        }

        if ($characteristicCode === null) {
            return false;
        }

        foreach ($characteristics as $root) {
            if ($this->dependsOn($slice, $characteristicCode, $root)) {
                return true;
            }
        }

        return false;
    }

    /**
     * characteristic_modify входит в проверку по коду или по признаку.
     *
     * Пустые `check_codes` и `check_keywords` — плоский эффект, он уже в листе.
     * Непустой список сторону открывает; стороны объединяются по OR.
     *
     * @param CharacteristicModifyEffect $effect Эффект.
     * @param string $checkCode Код проверки.
     * @param array<int, string> $keywords Признаки проверки.
     *
     * @return bool true, если эффект входит.
     */
    private function matchesCharacteristic(
        CharacteristicModifyEffect $effect,
        string $checkCode,
        array $keywords,
    ): bool {
        $codes = $effect->getCheckCodes();
        $scopeKeywords = $effect->getCheckKeywords();
        if ($codes === [] && $scopeKeywords === []) {
            return false;
        }

        if (in_array($checkCode, $codes, true)) {
            return true;
        }

        return $scopeKeywords !== [] && array_intersect($scopeKeywords, $keywords) !== [];
    }

    /**
     * Характеристика зависит от корня сама или через формулу min/max.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Проверяемая характеристика.
     * @param string $root Корень эффекта.
     * @param array<string, true> $seen Уже пройденные коды.
     *
     * @return bool true, если зависит.
     */
    private function dependsOn(CharacterRuleSlice $slice, string $code, string $root, array $seen = []): bool
    {
        if ($code === $root) {
            return true;
        }

        if (isset($seen[$code])) {
            return false;
        }

        $seen[$code] = true;
        $spec = $slice->findLive($code)?->getSpec();
        $formula = $spec instanceof CharacteristicSpec ? $spec->getFormula() : null;
        $parsed = is_string($formula) ? CharacterCharacteristicFormula::parse($formula) : null;
        if ($parsed === null) {
            return false;
        }

        foreach ($parsed['codes'] as $operand) {
            if ($this->dependsOn($slice, $operand, $root, $seen)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Дельта эффекта с учётом `scale`, `per_unit` и `max_abs`.
     *
     * @param CheckAdvantageEffect $effect Эффект.
     * @param int $magnitude Величина состояния.
     *
     * @return int Дельта.
     */
    private function delta(CheckAdvantageEffect $effect, int $magnitude): int
    {
        if ($magnitude === 0) {
            return 0;
        }

        if ($effect->getScale() === 'sign') {
            $delta = ($magnitude <=> 0) * $effect->getAmount();
        } elseif ($effect->isPerUnit()) {
            $delta = $effect->getAmount() * $magnitude;
        } else {
            $delta = $effect->getAmount();
        }

        $max = $effect->getMaxAbs();
        if ($max !== null) {
            $delta = max(-$max, min($max, $delta));
        }

        return $delta;
    }

    /**
     * Подпись источника как в TS: внешность отдельно, остальное — состояние.
     *
     * @param string $sourceCode Код источника.
     * @param string|null $stateName Имя правила состояния.
     *
     * @return string Подпись.
     */
    private function label(string $sourceCode, ?string $stateName): string
    {
        if ($sourceCode === self::SOURCE_APPEARANCE) {
            return 'внешность';
        }

        return 'Состояние (' . ($stateName ?? '') . ')';
    }
}
