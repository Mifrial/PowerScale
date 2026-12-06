import type { ActionEffect } from '@/modules/Roleplay/Rule/Dto/Ability/ActionEffect';
import { DAMAGE_TYPE_FORMS } from '@/modules/Roleplay/Rule/Constant/DAMAGE_TYPE_FORMS';
import {
  ADVANTAGE_SOURCE_ACTION,
  ADVANTAGE_SOURCE_CLAWS,
  ADVANTAGE_SOURCE_MULTI_ATTACK,
  ADVANTAGE_SOURCE_TRAINING,
} from '@/modules/Roleplay/Rule/Constant/ADVANTAGE_SOURCE';

type ModifierTrigger = Extract<ActionEffect, { type: 'action_modifier' }>['trigger'];
type ModifierOutcome = Extract<ActionEffect, { type: 'action_modifier' }>['effects'][number];

export class ActionEffectLabelService {
  describe(effect: ActionEffect, sourceLabel?: string): string {
    const body = this.body(effect);
    const code = 'source_code' in effect ? effect.source_code : undefined;
    const source = code ? this.sourceLabel(code) : (sourceLabel ?? this.defaultSource(effect));

    return source ? `${body} (${source})` : body;
  }

  private sourceLabel(code: string): string {
    if (code === ADVANTAGE_SOURCE_ACTION) return 'действие';
    if (code === ADVANTAGE_SOURCE_MULTI_ATTACK) return 'множественная атака';
    if (code === ADVANTAGE_SOURCE_TRAINING) return 'тренировки';
    if (code === ADVANTAGE_SOURCE_CLAWS) return 'Когти';

    return code;
  }

  private body(effect: ActionEffect): string {
    if (effect.type === 'current_action_attack_accuracy') {
      return `${effect.delta > 0 ? '+' : ''}${effect.delta} к точности текущего удара`;
    }
    if (effect.type === 'current_action_attack_reach') {
      return `дальность текущего удара +${this.stepFractionLabel(effect.step_fraction)} шага`;
    }
    if (effect.type === 'current_action_attack_characteristic_modifier') {
      const hitCount =
        effect.scope.hit_count === 'all'
          ? 'всех ударов'
          : effect.scope.hit_count === 1
            ? 'удара'
            : `первых ${effect.scope.hit_count} ударов`;
      const hands = effect.min_occupy_hands === undefined ? '' : `, если оружие в ${effect.min_occupy_hands}+ руках`;
      const types =
        effect.damage_type_codes && effect.damage_type_codes.length > 0
          ? ` (${effect.damage_type_codes.map((code) => this.damageTypeLabel(code)).join(', ')})`
          : '';

      return `${effect.delta > 0 ? '+' : ''}${effect.delta} к силе текущего ${hitCount}${hands}${types}`;
    }
    if (effect.type === 'current_action_attack_characteristic_from_success_rating') {
      return `+⌊РУ/${effect.floor_div}⌋ к силе удара, вплоть до +${effect.cap}`;
    }
    if (effect.type === 'current_action_check_modifier') {
      const hands = effect.min_occupy_hands === undefined ? '' : `, если оружие в ${effect.min_occupy_hands}+ руках`;

      return `${this.deltaLabel(effect.delta)} к текущим ${effect.check_codes.map((code) => this.checkLabel(code)).join(', ')}${hands}`;
    }
    if (effect.type === 'next_action_attack_cost') {
      return `${effect.delta > 0 ? '+' : ''}${effect.delta} ОД к следующей атаке, если она будет следующим действием`;
    }
    if (effect.type === 'next_action_attack_accuracy') {
      return `${effect.delta > 0 ? '+' : ''}${effect.delta} к точности первого удара следующей атаки${effect.same_target ? ' по той же цели' : ''}`;
    }
    if (effect.type === 'current_action_attack_dodge_soak') {
      const ignore = effect.ignore_at_sr != null ? `; при РУ ≥ ${effect.ignore_at_sr} смягчение игнорируется` : '';

      return `смягчение уклона ${effect.size_delta} размера${ignore}`;
    }
    if (effect.type === 'next_action_attack_dodge_soak_from_reaction') {
      const limit =
        effect.max_total_action_cost !== undefined
          ? `, если итоговая стоимость атаки не более ${effect.max_total_action_cost} ОД`
          : '';

      return `смягчение уклона цели первого удара следующей атаки −Реакция атакующего${limit}`;
    }
    if (effect.type === 'current_action_roll_score_adjust') {
      return `усиленное правило 6 и 1: единица ${effect.oneDelta > 0 ? '+' : ''}${effect.oneDelta}, грань ${effect.faceDelta}`;
    }
    if (effect.type === 'current_action_roll_face_remap') {
      return `${effect.from} считается за ${effect.to}`;
    }
    if (effect.type === 'next_action_attack_score_adjust') {
      return `следующая атака${effect.same_target ? ' по той же цели' : ''}: единица ${effect.oneDelta > 0 ? '+' : ''}${effect.oneDelta} успеха`;
    }
    if (effect.type === 'current_action_durability_shave') {
      const extra = effect.short_extra_on_first_one ? '; короткое оружие: первая единица ещё −1' : '';
      const types =
        effect.damage_type_codes && effect.damage_type_codes.length > 0
          ? ` (${effect.damage_type_codes.map((code) => this.damageTypeLabel(code)).join(', ')})`
          : '';

      return `единицы попадания срезают надёжность доспеха${types}${extra}`;
    }
    if (effect.type === 'require_previous_strike') {
      return `только сразу после удара с РУ ≥ ${effect.min_sr} по той же цели`;
    }
    if (effect.type === 'require_previous_attack') {
      return effect.all_damaged
        ? 'только сразу после атаки, каждый удар которой нанёс повреждения'
        : 'только сразу после атаки, против той же цели';
    }
    if (effect.type === 'prepared_defense_counter') {
      return `подготовка против ${effect.reaction} у цели`;
    }
    if (effect.type === 'attack_sr_from_previous') {
      return `+⌊РУ прошлого / ${effect.floor_div}⌋ к РУ, не больше удвоения этого удара`;
    }
    if (effect.type === 'last_strike_snapshot') {
      if (effect.hits.length === 0) return 'прошлый удар: нет целей';
      const hits = effect.hits.map((hit) => (hit.attackSr > 0 ? `попал, РУ ${hit.attackSr}` : 'промах')).join('; ');

      return `прошлый удар: ${hits}`;
    }
    if (effect.type === 'apply_state') {
      const base =
        typeof effect.amount === 'number'
          ? `накладывает состояние «${effect.state_code}» (${effect.amount})`
          : `накладывает состояние «${effect.state_code}»`;
      const details: string[] = [];
      const parameters = Object.entries(effect.parameter_map ?? {});
      if (parameters.length > 0) {
        details.push(`параметры: ${parameters.map(([key, value]) => `${key} ← ${value}`).join(', ')}`);
      }
      const choices = Object.entries(effect.choices ?? {});
      if (choices.length > 0) {
        details.push(`выбор: ${choices.map(([key, value]) => `${key} (потолок ${value})`).join(', ')}`);
      }

      return details.length > 0 ? `${base} (${details.join('; ')})` : base;
    }
    if (effect.type === 'action_modifier') {
      const check = effect.check
        ? `проверка ${this.checkName(effect.check.code)} против ${effect.check.difficulty}: успех — `
        : '';

      return `${this.modifierTriggerLabel(effect.trigger)} ${check}${effect.effects
        .map((outcome) => this.modifierOutcomeLabel(outcome))
        .join(', ')}`;
    }
    if (effect.type === 'next_spell_cast_difficulty') {
      const delta = effect.delta > 0 ? `+${effect.delta}` : `${effect.delta}`;

      return `${delta} к Сложности следующего сотворения волшебства, если стоимость не более ${effect.max_total_action_cost} ОД`;
    }

    return `${this.deltaLabel(effect.delta)} к ${effect.check_codes.map((code) => this.checkLabel(code)).join(', ')} до траты ${effect.amount} ${this.resourceLabel(effect.resource_code)}`;
  }

  private defaultSource(effect: ActionEffect): string | null {
    if (effect.type === 'apply_state') return null;
    if (effect.type === 'last_strike_snapshot' || effect.type === 'prepared_defense_counter') return null;
    if (effect.type === 'action_modifier') return 'модификатор';
    if (effect.type === 'next_spell_cast_difficulty' && effect.source_code === 'training') return 'тренировки';
    if (effect.type === 'current_action_check_modifier' && effect.source_code === 'action') {
      return 'действие';
    }
    if (effect.type === 'current_action_check_modifier' && effect.source_code === 'multi_attack') {
      return 'множественная атака';
    }
    if (
      effect.type === 'current_action_check_modifier' ||
      (effect.type === 'after_action_until_resource_spent_check_modifier' && effect.source_code !== 'action')
    ) {
      return 'обстоятельства';
    }
    if (effect.type === 'after_action_until_resource_spent_check_modifier') {
      return 'действие';
    }

    return 'действие';
  }

  private modifierTriggerLabel(trigger: ModifierTrigger): string {
    return { after_strike: 'после удара' }[trigger] ?? trigger;
  }

  private modifierOutcomeLabel(outcome: ModifierOutcome): string {
    if (outcome.type === 'skip_after_action') return 'без помехи действия';

    const internal = outcome.internal === true ? 'внутреннего ' : '';
    const arrow = outcome.size_delta < 0 ? '↓' : outcome.size_delta > 0 ? '↑' : '';
    const mode = outcome.mode === 'each' ? ' (за каждый удар)' : '';
    const ignored = outcome.ignore_defense && outcome.internal !== true ? ' (без защиты)' : '';

    return `${internal}${this.damageTypeLabel(outcome.damage_type_code)} [сила удара]${arrow}${mode}${ignored}`;
  }

  private damageTypeLabel(code: string): string {
    return DAMAGE_TYPE_FORMS[code]?.genitive ?? code;
  }

  private deltaLabel(delta: number): string {
    return delta < 0 ? `${Math.abs(delta)} помехи` : `${delta} преимущества`;
  }

  private checkName(code: string): string {
    return { 'check-willpower': 'Волю', 'check-hit': 'попадание' }[code] ?? code;
  }

  private checkLabel(code: string): string {
    return { hit: 'проверкам на попадание', 'check-hit': 'проверкам на попадание' }[code] ?? `проверкам ${code}`;
  }

  private resourceLabel(code: string): string {
    return { 'action-points': 'ОД' }[code] ?? code;
  }

  private stepFractionLabel(fraction: number): string {
    if (fraction === 0.5) return '½';
    if (fraction === 0.25) return '¼';

    return String(fraction);
  }
}
