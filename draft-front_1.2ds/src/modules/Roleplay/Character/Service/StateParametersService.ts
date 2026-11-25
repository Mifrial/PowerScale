import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CharacterPoisonValue } from '@/modules/Roleplay/Character/Dto/CharacterPoisonValue';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { PoisonSpec } from '@/modules/Roleplay/Rule/Dto/Poison/PoisonSpec';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import type { StatePeriodicity } from '@/modules/Roleplay/Rule/Dto/State/Periodicity';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/**
 * Типизированные виды параметров экземпляра состояния.
 *
 * Яд больше не отдельный блок строки: сила, периодичность, затухание и тип урона
 * лежат в `parameters` по схеме карточки, а правило-шаблон — в `sourceRuleCode`.
 */
export class StateParametersService {
  stateSpec(rules: Rule[], code: string): StateSpec | null {
    const rule = rules.find((candidate) => candidate.code === code && candidate.type === 'state');
    const spec = rule?.spec as StateSpec | undefined;

    return spec && spec.value_type ? spec : null;
  }

  /** Состояние-яд: DOT с уроном из параметра `strength`. */
  isPoisonState(state: CharacterStateValue, rules: Rule[]): boolean {
    const spec = this.stateSpec(rules, state.stateRuleCode);
    if (!spec) return false;
    for (const tick of spec.ticks ?? []) {
      if (tick.type === 'damage_over_time' && tick.damage.kind === 'parameter') return true;
    }

    return false;
  }

  /** Применённый яд из параметров строки и правила-шаблона. */
  poisonValue(state: CharacterStateValue, rules: Rule[]): CharacterPoisonValue {
    const template = state.sourceRuleCode
      ? rules.find((rule) => rule.code === state.sourceRuleCode && rule.type === 'poison')
      : undefined;
    const spec = template?.spec as PoisonSpec | undefined;
    const parameters = state.parameters ?? {};
    const strength = this.dimensional(parameters.strength);

    return {
      poisonRuleCode: state.sourceRuleCode ?? null,
      damage_type_code:
        typeof parameters.damage_type_code === 'string' ? parameters.damage_type_code : spec?.damage_type_code,
      strength: strength ?? spec?.default_strength,
      periodicity: this.periodicity(parameters.periodicity) ?? spec?.default_periodicity,
      decay: this.decay(parameters.decay) ?? spec?.default_decay,
      delay:
        typeof parameters.delay === 'number'
          ? Math.max(0, parameters.delay)
          : (spec?.default_delay ?? 0),
    };
  }

  /** Параметры строки для выбранного яда. */
  poisonParameters(value: CharacterPoisonValue): Record<string, unknown> {
    return {
      ...(value.strength ? { strength: value.strength } : {}),
      ...(value.damage_type_code ? { damage_type_code: value.damage_type_code } : {}),
      ...(value.periodicity ? { periodicity: value.periodicity } : {}),
      ...(value.decay ? { decay: value.decay } : {}),
      ...(typeof value.delay === 'number' ? { delay: Math.max(0, value.delay) } : {}),
    };
  }

  /** Узел decay как размерное число: fixed — размер 0. */
  decayDimensional(value: StateDecay | undefined): DimensionalNumberValue | null {
    if (!value) return null;
    if (value.kind === 'fixed') return { base: Math.trunc(value.value), size: 0 };
    if (value.kind === 'dimensional') return { base: value.base, size: value.size };

    return null;
  }

  /** Размерное число как узел decay. */
  dimensionalDecay(value: DimensionalNumberValue | null | undefined): StateDecay | undefined {
    if (!value) return undefined;

    return { kind: 'dimensional', base: Math.trunc(value.base), size: Math.trunc(value.size) };
  }

  private dimensional(value: unknown): DimensionalNumberValue | undefined {
    if (value && typeof value === 'object') {
      const pair = value as { base?: unknown; size?: unknown };
      if (typeof pair.base === 'number' && typeof pair.size === 'number') {
        return { base: pair.base, size: pair.size };
      }
    }

    return undefined;
  }

  private periodicity(value: unknown): StatePeriodicity | undefined {
    if (value && typeof value === 'object' && 'value' in value) return value as StatePeriodicity;

    return undefined;
  }

  private decay(value: unknown): StateDecay | undefined {
    if (value && typeof value === 'object' && 'kind' in value) return value as StateDecay;

    return undefined;
  }
}
