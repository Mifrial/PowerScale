import type { RaceSpec } from '@/modules/Roleplay/Rule/Dto/Race/RaceSpec';
import type { SpeciesSpec } from '@/modules/Roleplay/Rule/Dto/Race/SpeciesSpec';
import type { RaceAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/RaceAbilityRef';
import type { InheritedAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/InheritedAbilityRef';
import type { RaceCharacteristic } from '@/modules/Roleplay/Rule/Dto/Race/RaceCharacteristic';
import type { RacePurchaseLevel } from '@/modules/Roleplay/Rule/Dto/Race/RacePurchaseLevel';
import type { RaceCharacteristicMode } from '@/modules/Roleplay/Rule/Enum/Race/RaceCharacteristicMode';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

export class RaceSpecService {
  createEmptyRace(): RaceSpec {
    return {
      parent_race_code: null,
      cost_os: 0,
      characteristics: [],
      abilities: [],
    };
  }

  createEmptySpecies(): SpeciesSpec {
    return {
      parent_race_code: null,
      abilities: [],
    };
  }

  addCharacteristic(spec: RaceSpec): RaceSpec {
    const entry: RaceCharacteristic = {
      characteristic_code: '',
      mode: 'fixed',
      base: { base: 3, size: 0 },
    };

    return { ...spec, characteristics: [...spec.characteristics, entry] };
  }

  patchCharacteristic(
    spec: RaceSpec,
    index: number,
    key: 'characteristic_code' | 'mode',
    value: string | null,
  ): RaceSpec {
    const resolved = value ?? (key === 'mode' ? 'fixed' : '');
    const list = spec.characteristics.map((c, i) => {
      if (i !== index) return c;
      const next: RaceCharacteristic =
        key === 'characteristic_code'
          ? { ...c, characteristic_code: resolved }
          : { ...c, mode: resolved as RaceCharacteristicMode };
      if (key === 'mode' && resolved === 'fixed') {
        delete next.purchase;
      }

      return next;
    });

    return { ...spec, characteristics: list };
  }

  patchCharacteristicBase(spec: RaceSpec, index: number, value: DimensionalNumberValue | null): RaceSpec {
    const list = spec.characteristics.map((c, i) => (i === index ? { ...c, base: value ?? { base: 3, size: 0 } } : c));

    return { ...spec, characteristics: list };
  }

  removeCharacteristic(spec: RaceSpec, index: number): RaceSpec {
    return {
      ...spec,
      characteristics: spec.characteristics.filter((_, i) => i !== index),
    };
  }

  addPurchaseLevel(spec: RaceSpec, index: number): RaceSpec {
    const list = spec.characteristics.map((c, i) => {
      if (i !== index) return c;
      const purchase: RacePurchaseLevel[] = [...(c.purchase ?? []), { cost: 1, value: { base: 3, size: 0 } }];

      return { ...c, purchase };
    });

    return { ...spec, characteristics: list };
  }

  patchPurchaseLevel(
    spec: RaceSpec,
    index: number,
    levelIndex: number,
    key: 'cost' | 'value',
    value: number | DimensionalNumberValue | null,
  ): RaceSpec {
    const list = spec.characteristics.map((c, i) => {
      if (i !== index) return c;
      const purchase = (c.purchase ?? []).map((level, j) =>
        j === levelIndex
          ? key === 'cost'
            ? { ...level, cost: value as number }
            : { ...level, value: (value ?? { base: 3, size: 0 }) as DimensionalNumberValue }
          : level,
      );

      return { ...c, purchase };
    });

    return { ...spec, characteristics: list };
  }

  removePurchaseLevel(spec: RaceSpec, index: number, levelIndex: number): RaceSpec {
    const list = spec.characteristics.map((c, i) =>
      i === index ? { ...c, purchase: (c.purchase ?? []).filter((_, j) => j !== levelIndex) } : c,
    );

    return { ...spec, characteristics: list };
  }

  addAbility(spec: RaceSpec): RaceSpec {
    return {
      ...spec,
      abilities: [...spec.abilities, { ability_code: '', automatic: false }],
    };
  }

  patchAbility(spec: RaceSpec, index: number, key: 'ability_code' | 'automatic', value: string | boolean): RaceSpec {
    const abilities = spec.abilities.map((a, i) => (i === index ? { ...a, [key]: value } : a));

    return { ...spec, abilities };
  }

  /** Устанавливает/снимает потолок параметра «X» у способности расы. */
  patchAbilityParameter(spec: RaceSpec, index: number, code: string, value: DimensionalNumberValue | null): RaceSpec {
    const abilities = spec.abilities.map((a, i) => {
      if (i !== index) return a;
      if (value === null) {
        const { [code]: _dropped, ...rest } = a.parameters ?? {};

        return { ...a, parameters: Object.keys(rest).length ? rest : undefined };
      }

      return { ...a, parameters: { ...a.parameters, [code]: value } };
    });

    return { ...spec, abilities };
  }

  removeAbility(spec: RaceSpec, index: number): RaceSpec {
    return {
      ...spec,
      abilities: spec.abilities.filter((_, i) => i !== index),
    };
  }

  /**
   * Собирает наследуемые способности из цепочки предков-видов (обход parent_race_code вверх).
   * Порядок: ближний предок → дальний. При цикле обход останавливается (visited-set).
   */
  collectInheritedAbilities(
    startSpeciesCode: string | null,
    rulesByCode: Map<string, Rule>,
    visited?: Set<string>,
  ): InheritedAbilityRef[] {
    if (!startSpeciesCode) return [];
    const seen = visited ?? new Set<string>();
    if (seen.has(startSpeciesCode)) return [];
    seen.add(startSpeciesCode);

    const rule = rulesByCode.get(startSpeciesCode);
    if (!rule || rule.type !== 'species') return [];

    const spec = rule.spec as SpeciesSpec | null | undefined;
    const own = (spec?.abilities ?? []).map((a) => ({ ...a, fromName: rule.name }));
    const parent = spec?.parent_race_code ?? null;

    return [...own, ...this.collectInheritedAbilities(parent, rulesByCode, seen)];
  }

  /**
   * Все ссылки расы и предков-видов: дальний вид → ближний вид → раса
   * (последняя ссылка побеждает). Это и «Даёт способности» (automatic),
   * и «Даёт приобрести» (покупка).
   */
  referencedAbilities(raceRuleCode: string | null, rulesByCode: Map<string, Rule>): RaceAbilityRef[] {
    if (!raceRuleCode) return [];
    const rule = rulesByCode.get(raceRuleCode);
    if (!rule || (rule.type !== 'race' && rule.type !== 'species')) return [];
    const spec = rule.spec as RaceSpec | SpeciesSpec | null | undefined;
    const inherited = spec?.parent_race_code ? this.collectInheritedAbilities(spec.parent_race_code, rulesByCode) : [];

    return [...inherited, ...(spec?.abilities ?? [])];
  }

  /**
   * Автоматические ссылки расы и предков-видов. Это «Даёт способности» карточки расы.
   */
  automaticAbilities(raceRuleCode: string | null, rulesByCode: Map<string, Rule>): RaceAbilityRef[] {
    return this.referencedAbilities(raceRuleCode, rulesByCode).filter((ref) => ref.automatic);
  }

  /**
   * Ближайшая ссылка на каждую способность: своя ссылка расы, затем ближний вид.
   * Дубли по коду схлопываются — раса побеждает вид. С `automatic` фильтрует
   * «Даёт способности» и «Даёт приобрести» отдельно, сохраняя пару
   * автоматическая + доступная у одной способности (ядро 3 и докупка до 4).
   */
  nearestAbilities(
    raceRuleCode: string | null,
    rulesByCode: Map<string, Rule>,
    automatic?: boolean,
  ): (RaceAbilityRef & { fromName: string | null })[] {
    if (!raceRuleCode) return [];
    const rule = rulesByCode.get(raceRuleCode);
    if (!rule || (rule.type !== 'race' && rule.type !== 'species')) return [];

    const spec = rule.spec as RaceSpec | SpeciesSpec | null | undefined;
    const own = (spec?.abilities ?? []).map((ref) => ({ ...ref, fromName: null }));
    const inherited = spec?.parent_race_code ? this.collectInheritedAbilities(spec.parent_race_code, rulesByCode) : [];
    const result: (RaceAbilityRef & { fromName: string | null })[] = [];
    const seen = new Set<string>();
    for (const ref of [...own, ...inherited]) {
      if (automatic !== undefined && ref.automatic !== automatic) continue;
      if (seen.has(ref.ability_code)) continue;
      seen.add(ref.ability_code);
      result.push(ref);
    }

    return result;
  }

  /**
   * Покупка той же способности нужна только если поднимает её потолок:
   * ядро 3 + докупка до 4 — нужна, рога даром + рога за ОС — нет.
   */
  purchaseRaisesCap(purchase: RaceAbilityRef, free: RaceAbilityRef): boolean {
    if (!purchase.parameters || Object.keys(purchase.parameters).length === 0) return false;

    return Object.entries(purchase.parameters).some(([code, value]) => {
      const base = free.parameters?.[code];
      const numeric = (entry?: DimensionalNumberValue): number =>
        entry ? DimensionalNumber.from(entry).toNumber() : 0;

      return !base || numeric(value) > numeric(base);
    });
  }

  /** Код вида: сам `species` или предок расы по `parent_race_code`. */
  speciesCodeOf(code: string | null | undefined, rules: readonly Rule[]): string | null {
    if (!code) return null;
    const seen = new Set<string>();
    let current: string | null = code;
    while (current) {
      if (seen.has(current)) return null;
      seen.add(current);
      const rule = rules.find((entry) => entry.code === current);
      if (!rule) return null;
      if (rule.type === 'species') return current;
      if (rule.type !== 'race' || !rule.spec || typeof rule.spec !== 'object') return null;
      const parent = 'parent_race_code' in rule.spec ? rule.spec.parent_race_code : null;
      current = typeof parent === 'string' && parent ? parent : null;
    }

    return null;
  }
}
