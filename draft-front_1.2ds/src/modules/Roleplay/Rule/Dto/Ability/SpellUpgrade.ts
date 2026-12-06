import type { SpellCastEffect } from '@/modules/Roleplay/Rule/Dto/Ability/SpellCastEffect';
import type { SpellChain } from '@/modules/Roleplay/Rule/Dto/Ability/SpellChain';
import type { SpellChargeCapUpgrade } from '@/modules/Roleplay/Rule/Dto/Ability/SpellChargeCapUpgrade';
import type { SpellUpgradeScope } from '@/modules/Roleplay/Rule/Dto/Ability/SpellUpgradeScope';
import type { SpellUpgradeSteps } from '@/modules/Roleplay/Rule/Dto/Ability/SpellUpgradeSteps';

/**
 * Пакет улучшения каста. Поля плоской формы оставлены только для чтения ревизий ≤ 115;
 * `SpellUpgradeNormalizer` приводит их к `effects[]`.
 */
export interface SpellUpgrade {
  activation?: 'cast' | 'passive';
  effects?: SpellCastEffect[];
  scope?: SpellUpgradeScope;
  steps?: SpellUpgradeSteps;

  /** Старое плоское поле: дельта ОД. */
  action_point_delta?: number;
  /** Старый потолок зарядов. */
  charge_cap?: SpellChargeCapUpgrade;
  /** Старое преимущество проверки сотворения. */
  check_advantage?: number;
  /** Старое «любой путь». */
  any_path?: boolean;
  /** Старое пробитие на шаг. */
  resistance_penetration_per_step?: number;
  /** Старые признаки заклинания. */
  keyword_codes?: string[];
  /** Старый источник преимущества. */
  check_advantage_source?: string;
  /** Старая дальность. */
  range?: { power_per_step: number; control_base: number };
  /** Старое постоянство состояния. */
  state_permanence?: boolean;
  /** Старое «любое заклинание». */
  any_spell?: boolean;
  /** Старый заём маны предмета. */
  resource_spend?: {
    resource_kind: 'item_mana';
    power_per_spend: number;
    control_per_spend: number;
  };
  /** Старая цепь. */
  chain?: SpellChain;
}
