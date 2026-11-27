import type { DimensionalFormula } from '@/modules/Roleplay/Rule/Dto/Ability/DimensionalFormula';

/** Условие ветвления скалярной формулы. */
export type ScalarCondition =
  | { type: 'is_set'; field: string }
  | { type: 'is_true'; field: string }
  | { type: 'gte'; left: ScalarFormula; right: ScalarFormula }
  | { type: 'state_present'; state_code: string };

/** Формула скалярного поля. */
export type ScalarFormula =
  | { type: 'fixed'; value: number }
  | { type: 'parameter'; parameter_code: string; per_unit: number }
  | { type: 'parameter_floor_div'; parameter_code: string; divisor: number }
  | { type: 'ability_level'; ability_code: string; multiplier?: number; offset?: number }
  /** База размерного значения после переноса на средний размер. */
  | { type: 'to_scalar'; value: DimensionalFormula }
  | { type: 'characteristic_size'; characteristic_code: string }
  | { type: 'characteristic_size_positive'; characteristic_code: string }
  | {
      type: 'characteristic_size_gap';
      characteristic_code_from: string;
      characteristic_code_to: string;
    }
  /** Целое частное значения характеристики: «уменьшить на размер, затем к числу». */
  | { type: 'characteristic_floor_div'; characteristic_code: string; divisor: number }
  /** Поле строки состояния: `value` или `parameters.<code>`. */
  | { type: 'state_field'; field: string; state_code?: string | null }
  /** Поле цели `state_modify`; вне его контекста — ошибка. */
  | { type: 'target_field'; field: string }
  /** Итог number sum/max-состояния. */
  | { type: 'state_total'; state_code: string }
  /** Текущая мана оцениваемого предмета (контекст предмета, не листа). */
  | { type: 'item_mana' }
  | { type: 'add'; items: ScalarFormula[] }
  /** Левая свёртка: первый минус остальные. */
  | { type: 'subtract'; items: ScalarFormula[] }
  | { type: 'multiply'; items: ScalarFormula[] }
  | { type: 'floor_div'; dividend: ScalarFormula; divisor: ScalarFormula }
  | { type: 'min'; items: ScalarFormula[] }
  | { type: 'max'; items: ScalarFormula[] }
  | { type: 'clamp'; value: ScalarFormula; min?: ScalarFormula; max?: ScalarFormula }
  | { type: 'if'; condition: ScalarCondition; then: ScalarFormula; else: ScalarFormula };
