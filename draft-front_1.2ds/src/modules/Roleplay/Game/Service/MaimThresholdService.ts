import type { AbilitySpecBase } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpecBase';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import {
  MAIM_THRESHOLD_DEFAULTS,
  MAIM_THRESHOLD_KEYS,
} from '@/modules/Roleplay/Rule/Dto/State/MaimThresholds';
import type { MaimThresholdKey, MaimThresholds } from '@/modules/Roleplay/Rule/Dto/State/MaimThresholds';
import { raceSpecService } from '@/modules/Roleplay/Rule/init';

type ThresholdVersion = Pick<CharacterVersion, 'abilities' | 'raceRuleCode'>;

/**
 * Эффективные пороги увечья: база карточки `maim` плюс гранты активных способностей.
 *
 * Автоматические расовые способности берутся по ссылкам расы и её предков;
 * купленные — из `version.abilities`. Блок гранта применяется, если его уровень
 * не выше купленного; грант нижнего блока — только при `permanent !== false`.
 */
export class MaimThresholdService {
  constructor(private readonly races = raceSpecService) {}

  /** Базовые пороги из карточки состояния с флагом `maim`. */
  base(rules: Rule[]): MaimThresholds {
    const rule = rules.find((candidate) => {
      const spec = candidate.spec as StateSpec | undefined;

      return candidate.type === 'state' && spec?.maim === true;
    });
    const spec = rule?.spec as StateSpec | undefined;

    return { ...MAIM_THRESHOLD_DEFAULTS, ...(spec?.maim_thresholds ?? {}) };
  }

  /** Базовые пороги плюс сдвиги активных способностей персонажа. */
  resolve(rules: Rule[], version?: ThresholdVersion | null): MaimThresholds {
    const base = this.base(rules);
    if (!version) return base;

    const byCode = new Map(rules.map((rule) => [rule.code, rule]));
    const donors = new Map<string, number>();
    for (const ref of this.races.automaticAbilities(version.raceRuleCode ?? null, byCode)) {
      donors.set(ref.ability_code, Math.max(donors.get(ref.ability_code) ?? 0, 1));
    }
    for (const ability of version.abilities) {
      if (ability.level < 1) continue;
      donors.set(ability.ruleCode, Math.max(donors.get(ability.ruleCode) ?? 0, ability.level));
    }

    const deltas: Partial<Record<MaimThresholdKey, number>> = {};
    for (const [code, level] of donors) {
      const spec = byCode.get(code)?.spec as AbilitySpecBase | undefined;
      if (!spec) continue;
      for (const block of spec.grants ?? []) {
        if (block.level > level) continue;
        for (const grant of block.grants) {
          if (grant.type !== 'injury_threshold_adjust') continue;
          if (block.level !== level && grant.permanent === false) continue;
          deltas[grant.threshold] = (deltas[grant.threshold] ?? 0) + grant.amount;
        }
      }
    }

    return this.apply(base, deltas);
  }

  private apply(base: MaimThresholds, deltas: Partial<Record<MaimThresholdKey, number>>): MaimThresholds {
    if (MAIM_THRESHOLD_KEYS.every((key) => !deltas[key])) return base;
    const result = { ...base };
    for (const key of MAIM_THRESHOLD_KEYS) {
      result[key] += deltas[key] ?? 0;
    }

    return result;
  }
}
