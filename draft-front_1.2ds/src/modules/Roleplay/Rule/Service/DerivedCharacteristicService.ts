import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { ParsedDerivedFormula } from '@/modules/Roleplay/Rule/Dto/ParsedDerivedFormula';
import type { CharacteristicSpec } from '@/modules/Roleplay/Rule/Dto/CharacteristicSpec';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { DerivedOperator } from '@/modules/Roleplay/Rule/Enum/DerivedOperator';

export class DerivedCharacteristicService {
  /** Разбирает формулу производной характеристики вида `min(a, b)` / `max(a, b)`. */
  parseDerivedFormula(formula: string): ParsedDerivedFormula | null {
    const match = formula.trim().match(/^(min|max)\(\s*([^,]+)\s*,\s*([^)]+)\)$/i);
    if (!match) return null;

    return { operator: match[1].toLowerCase() as DerivedOperator, codes: [match[2].trim(), match[3].trim()] };
  }

  /** Коды, на которые ложится дельта: операнды формулы или сам код. */
  targetCodes(code: string, rules: Rule[]): string[] {
    const rule = rules.find((item) => item.code === code && item.type === 'characteristic');
    const spec = rule?.spec as CharacteristicSpec | undefined;
    const parsed = spec?.type === 'characteristic' && spec.formula ? this.parseDerivedFormula(spec.formula) : null;

    return parsed ? parsed.codes : [code];
  }

  /** Характеристика — сама `root` или производная (formula min/max) от неё. */
  dependsOn(code: string, root: string, rules: Rule[], seen = new Set<string>()): boolean {
    if (code === root) return true;
    if (seen.has(code)) return false;
    seen.add(code);
    const rule = rules.find((item) => item.code === code && item.type === 'characteristic');
    const spec = rule?.spec as CharacteristicSpec | undefined;
    const parsed = spec?.type === 'characteristic' && spec.formula ? this.parseDerivedFormula(spec.formula) : null;
    if (!parsed) return false;

    return parsed.codes.some((item) => this.dependsOn(item, root, rules, seen));
  }

  /** Значение производной характеристики как min/max значений баз (по значению, без округления). */
  evaluateDerivedValue(
    formula: string | ParsedDerivedFormula,
    valueOf: (code: string) => DimensionalNumberValue | undefined,
  ): DimensionalNumberValue | null {
    const parsed = typeof formula === 'string' ? this.parseDerivedFormula(formula) : formula;
    if (!parsed) return null;

    const [a, b] = parsed.codes;
    const av = valueOf(a);
    const bv = valueOf(b);
    if (av === undefined || bv === undefined) return null;

    if (parsed.operator === 'min') {
      return new DimensionalNumber(av).compare(new DimensionalNumber(bv)) <= 0 ? av : bv;
    }

    return new DimensionalNumber(av).compare(new DimensionalNumber(bv)) >= 0 ? av : bv;
  }
}
