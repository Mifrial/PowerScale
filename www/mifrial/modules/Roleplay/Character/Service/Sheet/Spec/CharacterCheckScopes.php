<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet\Spec;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\StateEffectiveFields;
use Mifrial\Roleplay\Rule\Dto\Spec\CharacteristicSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\State\CheckAdvantageEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;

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
            foreach ($spec->getEffects() as $effect) {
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
