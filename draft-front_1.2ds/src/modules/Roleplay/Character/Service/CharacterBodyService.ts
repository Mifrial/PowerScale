import type { CharacterBody } from '@/modules/Roleplay/Character/Dto/CharacterBody';
import type { CharacterBuild } from '@/modules/Roleplay/Character/Dto/Editor/CharacterBuild';
import { characterHeightService } from '@/modules/Roleplay/Character/Service/CharacterHeightService';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import { HUMANOID_BODY_BASE, type BodyBaseSpec } from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';
import { bodyPlanService, raceSpecService } from '@/modules/Roleplay/Rule/init';

/**
 * Тело персонажа: рост листа и база шаблона.
 *
 * База берётся из `body_plan` цепочки вид → раса и сдвигается только
 * автоматическими и купленными чертами с `base_size_delta`.
 */
export class CharacterBodyService {
  resolve(build: CharacterBuild, rules: Rule[]): CharacterBody {
    const raceCode = build.raceRuleCode;
    const plan = bodyPlanService.resolve(raceCode, rules);

    return {
      height: characterHeightService.resolve(rules, raceCode, build.height),
      base: this.shifted(plan.base, this.delta(build, rules)),
    };
  }

  /** Размерное число в ипари: `{base,size}` → число. */
  toIpari(value: DimensionalNumberValue): number {
    return value.base * 2 ** value.size;
  }

  /**
   * Сдвигает радиус в единицах сцены на размеры.
   *
   * Повторяет серверный `CharacterBody::shiftRadius`: осторожное движение
   * уменьшает габарит на размер, то есть вдвое с округлением вверх.
   */
  shiftRadius(radius: number, shift: number): number {
    let value = Math.max(1, Math.round(radius));
    const steps = Math.min(30, Math.abs(Math.trunc(shift)));
    if (shift < 0) {
      for (let index = 0; index < steps; index += 1) {
        value = Math.max(1, Math.ceil(value / 2));
      }

      return value;
    }

    return Math.max(1, value * 2 ** steps);
  }

  private delta(build: CharacterBuild, rules: Rule[]): number {
    const byCode = new Map(rules.map((rule) => [rule.code, rule]));
    const codes = new Set(
      raceSpecService.automaticAbilities(build.raceRuleCode, byCode).map((ref) => ref.ability_code),
    );
    for (const ability of build.abilities) {
      if (ability.level > 0) codes.add(ability.ruleCode);
    }

    let delta = 0;
    for (const code of codes) {
      const rule = byCode.get(code);
      if (rule?.type !== 'ability') continue;
      const spec = rule.spec as { base_size_delta?: number } | undefined;
      delta += spec?.base_size_delta ?? 0;
    }

    return delta;
  }

  private shifted(base: BodyBaseSpec, delta: number): BodyBaseSpec {
    if (delta === 0) return base;

    return {
      ...base,
      width: this.shift(base.width, delta),
      depth: this.shift(base.depth, delta),
      length: base.length ? this.shift(base.length, delta) : null,
    };
  }

  private shift(value: DimensionalNumberValue, delta: number): DimensionalNumberValue {
    const shifted = { base: value.base, size: value.size + delta };
    if (shifted.base <= 0) return HUMANOID_BODY_BASE.width;

    return shifted;
  }
}

export const characterBodyService = new CharacterBodyService();
