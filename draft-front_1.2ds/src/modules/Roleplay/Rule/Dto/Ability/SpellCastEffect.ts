import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { SpellChain } from '@/modules/Roleplay/Rule/Dto/Ability/SpellChain';

/** Один эффект улучшения каста или магического инструмента. */
export type SpellCastEffect =
  | { type: 'action_points'; value: number }
  | { type: 'resistance_penetration'; value: number; per_step?: boolean; source?: string }
  | { type: 'check_advantage'; value: number; source?: string }
  | { type: 'range'; power_per_step: number; control_base: number }
  | {
      type: 'resource_spend';
      resource_kind: 'item_mana';
      power_per_spend: number;
      control_per_spend: number;
    }
  | {
      type: 'chain';
      min: DimensionalNumberValue;
      retarget: 'from_last_hit';
      same_target: 'via_other';
      damage_size_per_hop: number;
    }
  | {
      type: 'charge_cap';
      base: number;
      steps: { min_experience: number; cap?: number; per_experience?: number }[];
      experience_keyword_code: string;
    }
  | { type: 'state_permanence' };

/** Цепь из эффекта пакета или null. */
export function spellCastEffectChain(effect: SpellCastEffect | undefined): SpellChain | null {
  if (!effect || effect.type !== 'chain') {
    return null;
  }

  return {
    min: effect.min,
    retarget: effect.retarget,
    same_target: effect.same_target,
    damage_size_per_hop: effect.damage_size_per_hop,
  };
}
