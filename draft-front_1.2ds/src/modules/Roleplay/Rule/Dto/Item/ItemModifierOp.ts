import type { DimensionalFormula } from '@/modules/Roleplay/Rule/Dto/Ability/DimensionalFormula';
import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { SpellCastEffect } from '@/modules/Roleplay/Rule/Dto/Ability/SpellCastEffect';

/** Структурная операция модификатора предмета. Применяется к клону ItemSpec в applyStack. */
export type ItemModifierOp =
  | { type: 'weight'; factor?: number; add_kg?: number }
  | { type: 'min_strength'; delta: number }
  | { type: 'durability'; delta?: number; add_size?: number; delta_formula?: ScalarFormula }
  | { type: 'block'; factor?: number; add?: number; add_size?: number }
  | { type: 'defense'; factor?: number; add?: number; add_size?: number; min?: number }
  | {
      type: 'defense_slot';
      value: DimensionalFormula;
      durability?: number;
      protects_internal?: boolean;
    }
  | { type: 'armor_reliability'; set?: number; add?: number }
  | { type: 'mana_capacity'; set?: number; add?: number }
  | { type: 'max_agility'; delta?: number; add_size?: number }
  | { type: 'strength_penalty'; add?: number; set?: number | null }
  | { type: 'characteristic_modify'; characteristic_code: string; add?: number; set?: number | null }
  | { type: 'characteristic_limit'; characteristic_code: string; delta?: number; add_size?: number }
  | {
      type: 'action_strength';
      field: 'damage' | 'penetration' | 'strength';
      /** Характеристика силы действия; нужна только для field 'strength' (по умолчанию strength). */
      characteristic_code?: string;
      delta: number;
      /** Скалярная прибавка к дельте; без вычислителя даёт 0. */
      delta_formula?: ScalarFormula;
      profiles?: ('strike' | 'throw' | 'shoot')[];
      damage_type_codes?: string[];
    }
  | {
      type: 'resistance';
      damage_type_code: string;
      mode: 'add' | 'add_size' | 'max' | 'remove';
      value: number;
      /** Сдвиг размера при add. */
      size?: number;
      /** Надёжность нового слоя. */
      durability?: number;
    }
  | { type: 'keyword'; add?: string[]; remove?: string[] }
  | { type: 'min_action_cost'; min: number }
  | { type: 'magic_conductor'; value: number }
  | { type: 'spell_effect'; effect: SpellCastEffect }
  | { type: 'advantage'; delta: number; source_code: string }
  | { type: 'check_advantage'; delta: number; characteristic_codes: string[]; includes_hit?: boolean };
