import type { DimensionalFormula } from '@/modules/Roleplay/Rule/Dto/Ability/DimensionalFormula';
import { DIMENSIONAL_FORMULA_MODES } from '@/modules/Roleplay/Rule/Constant/Ability/DIMENSIONAL_FORMULA_MODES';

/** Режимы значения слоя защиты: размерные, включая свёртки `max`/`min`. */
export const ITEM_MODIFIER_DEFENSE_VALUE_MODES: DimensionalFormula['type'][] = [
  ...DIMENSIONAL_FORMULA_MODES,
  'max',
  'min',
];
