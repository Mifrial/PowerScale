import type { DamageOverTimeTick } from '@/modules/Roleplay/Rule/Dto/State/DamageOverTimeTick';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';
import type { PoisonSpec } from '@/modules/Roleplay/Rule/Dto/Poison/PoisonSpec';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/**
 * Запросы к спеке состояния по возможностям, а не по кодам правил.
 *
 * Поведение карточки задают её тики и параметры: горение/яд/отклонение больше не
 * помечаются отдельными флагами, поэтому потребитель спрашивает «есть ли DOT»,
 * «есть ли шаг значения» и т.п.
 */
export class StateSpecQueryService {
  stateSpec(rule: Rule | undefined): StateSpec | null {
    if (!rule || rule.type !== 'state') return null;
    const spec = rule.spec as StateSpec | undefined;

    return spec && spec.value_type ? spec : null;
  }

  specByCode(rules: Rule[], code: string): StateSpec | null {
    return this.stateSpec(rules.find((rule) => rule.code === code && rule.type === 'state'));
  }

  /** Тик периодического урона карточки. */
  dotTick(spec: StateSpec): DamageOverTimeTick | null {
    for (const tick of spec.ticks ?? []) {
      if (tick.type === 'damage_over_time') return tick;
    }

    return null;
  }

  /** Коды состояний с периодическим уроном. */
  dotStateCodes(rules: Rule[]): string[] {
    return rules
      .filter((rule) => {
        const spec = this.stateSpec(rule);

        return spec !== null && this.dotTick(spec) !== null;
      })
      .map((rule) => rule.code);
  }

  /** Код состояния-яда: явная ссылка карточки яда, иначе DOT с уроном из параметра `strength`. */
  poisonStateCode(rules: Rule[]): string | null {
    for (const rule of rules) {
      if (rule.type !== 'poison') continue;
      const target = (rule.spec as PoisonSpec | undefined)?.target_state_code;
      if (typeof target === 'string' && target !== '') return target;
    }

    for (const rule of rules) {
      const spec = this.stateSpec(rule);
      const tick = spec ? this.dotTick(spec) : null;
      if (spec && tick && tick.damage.kind === 'parameter') return rule.code;
    }

    return null;
  }

  /** Код состояния магического отклонения: шаг значения на каждом ходу. */
  deviationStateCode(rules: Rule[]): string | null {
    for (const rule of rules) {
      const spec = this.stateSpec(rule);
      if (!spec) continue;
      for (const tick of spec.ticks ?? []) {
        if (tick.type === 'state_value_step' && tick.field === 'value') return rule.code;
      }
    }

    return null;
  }

  /** Код состояния, объявившего проверку прироста. */
  increaseCheckStateCodes(rules: Rule[]): string[] {
    return rules
      .filter((rule) => {
        const spec = this.stateSpec(rule);

        return spec !== null && typeof spec.increase_check_code === 'string' && spec.increase_check_code !== '';
      })
      .map((rule) => rule.code);
  }
}
