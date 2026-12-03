import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';

/** Режимы скалярной прибавки к дельте операции модификатора предмета. */
export const ITEM_MODIFIER_DELTA_FORMULA_MODES: ScalarFormula['type'][] = [
  'fixed',
  'characteristic_size',
  'characteristic_size_positive',
  'characteristic_size_gap',
];
