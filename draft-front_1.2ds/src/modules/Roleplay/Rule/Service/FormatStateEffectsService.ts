import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { StateEffect } from '@/modules/Roleplay/Rule/Dto/State/StateEffect';
import type { StatePeriodicity } from '@/modules/Roleplay/Rule/Dto/State/Periodicity';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import type { StateTickEffect } from '@/modules/Roleplay/Rule/Dto/State/StateTickEffect';
import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import { formatPeriodicity } from '@/modules/Roleplay/Rule/Utils/State/formatPeriodicity';
import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import { damageTypeSpecService } from '@/modules/Roleplay/Rule/Service/Instance/damageTypeSpecService';

export class FormatStateEffectsService {
  periodicityLabel(value: StatePeriodicity | undefined): string {
    if (!value) return 'каждый ход';

    return formatPeriodicity(value.value, value.step);
  }

  decayLabel(value: StateDecay | undefined, nameByCode: (code: string) => string): string {
    if (!value) return '0';
    switch (value.kind) {
      case 'fixed':
        return String(value.value);
      case 'dimensional':
        return new DimensionalNumber({ base: value.base, size: value.size }).toString();
      case 'characteristic':
        return `${nameByCode(value.characteristic_code)}${value.modifier ? ` ${value.modifier >= 0 ? '+' : ''}${value.modifier}` : ''}`;
      case 'check':
        return `проверка по ${nameByCode(value.characteristic_code)}`;
    }
  }

  damageSourceLabel(damage: Extract<StateEffect, { type: 'damage_over_time' }>['damage']): string {
    if (damage.kind === 'fixed') return String(damage.amount);
    if (damage.kind === 'parameter') return `параметр ${damage.parameter}`;

    return 'значение состояния';
  }

  /** Ограничение модификатора: проверки, коды и группы типов урона. */
  private scopeLabel(effect: Extract<StateEffect, { type: 'characteristic_modify' }>): string {
    const parts: string[] = [];
    if (effect.check_codes?.length) parts.push(`проверки: ${effect.check_codes.join(', ')}`);
    if (effect.check_keywords?.length) parts.push(`признаки проверки: ${effect.check_keywords.join(', ')}`);
    if (effect.damage_type_codes?.length) parts.push(`урон: ${effect.damage_type_codes.join(', ')}`);
    if (effect.damage_type_groups?.length) parts.push(`группы урона: ${effect.damage_type_groups.join(', ')}`);

    return parts.length ? ` (${parts.join('; ')})` : '';
  }

  /** Профиль урона со временем одной строкой: «Урон: 3, каждые 2 хода, затухание 1». */ dotEffectLabel(
    effect: Extract<StateEffect, { type: 'damage_over_time' }>,
    nameByCode: (code: string) => string,
  ): string {
    const parts = [`Урон: ${this.damageSourceLabel(effect.damage)}`];
    if (effect.damage_type_code) parts.push(nameByCode(effect.damage_type_code));
    parts.push(this.periodicityLabel(effect.periodicity));
    if (effect.decay) parts.push(`затухание ${this.decayLabel(effect.decay, nameByCode)}`);

    return parts.join(', ');
  }

  /** Подпись тика состояния: одна строка для карточки, выбора кода и чата. */
  stateTickLabel(tick: StateTickEffect, nameByCode: (code: string) => string): string {
    if (tick.type === 'state_add') return `Добавляет «${nameByCode(tick.target_state_code)}»`;
    if (tick.type === 'state_remove') {
      return `Снимает ${this.scalarLabel(tick.amount)} с «${nameByCode(tick.target_state_code)}»`;
    }
    if (tick.type === 'state_raise') return `Поднимает «${nameByCode(tick.target_state_code)}» каждые ${tick.every}`;
    if (tick.type === 'state_value_step') return `Шаг ${tick.field === 'value' ? 'значения' : 'срока'}`;
    if (tick.type === 'parameter_check') return `Проверка «${nameByCode(tick.check_code)}» параметра ${tick.parameter}`;
    if (tick.type === 'state_check') {
      return `Проверка «${nameByCode(tick.check_code)}» → «${nameByCode(tick.target_state_code)}»`;
    }

    return this.dotEffectLabel(tick, nameByCode);
  }

  /** Скалярная формула коротко: фиксированное число или пометка. */
  private scalarLabel(formula: ScalarFormula): string {
    return formula.type === 'fixed' ? String(formula.value) : 'по формуле';
  }

  /** Знак перед числом: «+3», «−1»; минус приходит из самого числа. */
  private signed(value: number | string): string {
    const text = String(value);

    return text.startsWith('-') ? text : `+${text}`;
  }

  /** Дательный падеж типа урона для «сопротивления магии»; без правила — имя как есть. */
  private damageTypeDative(code: string, rules: Rule[], nameByCode: (code: string) => string): string {
    return damageTypeSpecService.damageTypeForms(code, rules)?.dative || nameByCode(code);
  }

  stateEffectLabel(effect: StateEffect, nameByCode: (code: string) => string, rules: Rule[] = []): string {
    if (effect.type === 'characteristic_modify') {
      const per = effect.per_unit ? ' за каждую единицу состояния' : '';

      return `${nameByCode(effect.characteristic_code)} ${this.signed(effect.amount)}${per}${this.scopeLabel(effect)}`;
    }
    if (effect.type === 'resource_limit_modify') {
      const per = effect.per_unit ? ' за единицу' : '';

      return `Лимит ${nameByCode(effect.resource_code)} ${this.signed(effect.amount)}${per}`;
    }
    if (effect.type === 'resource_limit_set') {
      return `Лимит ${nameByCode(effect.resource_code)} = ${effect.value}`;
    }
    if (effect.type === 'check_advantage') {
      const amount = `${effect.amount >= 0 ? '+' : ''}${effect.amount}`;
      const per = effect.per_unit ? ' за единицу' : effect.scale === 'sign' ? ' по знаку' : '';
      const scoped =
        Boolean(effect.includes_hit) ||
        (effect.characteristic_codes?.length ?? 0) > 0 ||
        (effect.check_codes?.length ?? 0) > 0;
      if (!scoped) return `Помехи/преимущества на все проверки ${amount}${per}`;
      const parts: string[] = [];
      if (effect.includes_hit) parts.push('попадание');
      for (const code of effect.characteristic_codes ?? []) parts.push(nameByCode(code));
      if (effect.characteristic_codes?.length) parts.push('производные');
      for (const code of effect.check_codes ?? []) parts.push(nameByCode(code));

      return `Помехи/преимущества на ${parts.join(', ')} ${amount}${per}`;
    }
    if (effect.type === 'sense_status') {
      const status = effect.status ?? 'absent';
      const label =
        status === 'absent'
          ? 'лишение'
          : status === 'vague'
            ? 'смутное'
            : status === 'imprecise'
              ? 'неточное'
              : 'точное';

      return `Чувство ${nameByCode(effect.sense_code)}: ${label}`;
    }
    if (effect.type === 'resistance') {
      const internal = effect.protects_internal ? ', внутренний урон' : '';
      const value = this.signed(new DimensionalNumber(effect.value).toString());
      const dative = this.damageTypeDative(effect.damage_type_code, rules, nameByCode);

      return `${value} сопротивления ${dative} от «${nameByCode(effect.source_code)}»${internal}`;
    }
    if (effect.type === 'defense') {
      const durability = effect.durability == null ? ', без износа' : `, надёжность ${effect.durability}`;
      const value = this.signed(new DimensionalNumber(effect.value).toString());

      return `${value} защиты от «${nameByCode(effect.source_code)}»${durability}`;
    }
    if (effect.type === 'defense_slot') {
      const value = this.signed(new DimensionalNumber(effect.value).toString());
      const item = nameByCode(effect.target_item_code);

      return `${value} защиты от «${nameByCode(effect.source_code)}» (${item})`;
    }
    if (effect.type === 'state_modify') {
      return `Модификатор состояния ${nameByCode(effect.target_state_code)}: ${effect.target}, ${effect.operation}`;
    }

    return this.dotEffectLabel(effect, nameByCode);
  }
}
