import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RaceHeight } from '@/modules/Roleplay/Rule/Dto/Race/RaceHeight';
import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { SpeciesSpec } from '@/modules/Roleplay/Rule/Dto/Race/SpeciesSpec';

/** Средний рост, если ни вид, ни раса диапазон не задали: человеческое среднее. */
const DEFAULT_HEIGHT: DimensionalNumberValue = { base: 9, size: -3 };

/**
 * Рост персонажа: диапазон расы по цепочке вид → раса и выбранное значение.
 *
 * Ближайшее заданное значение переопределяет предка. Без диапазона действует
 * человеческое среднее, чтобы старые ревизии не ломали движение.
 */
export class CharacterHeightService {
  /** Диапазон роста расы. */
  range(rules: Rule[], raceCode: string | null): RaceHeight {
    const byCode = new Map(rules.map((rule) => [rule.code, rule]));
    const seen = new Set<string>();
    let code = raceCode;

    while (code !== null && code !== '' && !seen.has(code)) {
      seen.add(code);
      const rule = byCode.get(code);
      if (!rule || (rule.type !== 'race' && rule.type !== 'species')) break;

      const spec = rule.spec as RaceSpec | SpeciesSpec | undefined;
      if (spec?.height) return spec.height;

      code = spec?.parent_race_code ?? null;
    }

    return { min: DEFAULT_HEIGHT, avg: DEFAULT_HEIGHT, max: DEFAULT_HEIGHT };
  }

  /** Выбранный рост или среднее расы. */
  resolve(rules: Rule[], raceCode: string | null, choice: unknown): DimensionalNumberValue {
    const range = this.range(rules, raceCode);
    const value = this.choice(choice);
    if (value === null) return range.avg;

    return this.clamp(range, value);
  }

  /** Разбирает сохранённый выбор `{base,size}`. */
  choice(value: unknown): DimensionalNumberValue | null {
    if (value === null || value === undefined || typeof value !== 'object' || Array.isArray(value)) return null;
    const record = value as Record<string, unknown>;
    if (typeof record.base !== 'number' || typeof record.size !== 'number') return null;

    return { base: record.base, size: record.size };
  }

  /** Рост внутри диапазона включительно. */
  contains(range: RaceHeight, value: DimensionalNumberValue): boolean {
    return (
      DimensionalNumber.from(value).compare(DimensionalNumber.from(range.min)) >= 0 &&
      DimensionalNumber.from(value).compare(DimensionalNumber.from(range.max)) <= 0
    );
  }

  /** Сантиметры роста: 1 ипари = 1,5 м, floor на конце. */
  toCentimeters(value: DimensionalNumberValue): number {
    return Math.floor(value.base * 2 ** value.size * 150);
  }

  /** Прижимает рост к диапазону. */
  clamp(range: RaceHeight, value: DimensionalNumberValue): DimensionalNumberValue {
    const number = DimensionalNumber.from(value);
    if (number.compare(DimensionalNumber.from(range.min)) < 0) return range.min;
    if (number.compare(DimensionalNumber.from(range.max)) > 0) return range.max;

    return value;
  }
}

export const characterHeightService = new CharacterHeightService();
