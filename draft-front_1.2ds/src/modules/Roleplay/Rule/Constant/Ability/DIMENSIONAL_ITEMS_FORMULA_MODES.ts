import type { DimensionalFormula } from '@/modules/Roleplay/Rule/Dto/Ability/DimensionalFormula';
import { DIMENSIONAL_FORMULA_MODES } from '@/modules/Roleplay/Rule/Constant/Ability/DIMENSIONAL_FORMULA_MODES';

/** Режимы вложенных формул узлов `max`/`min`: размерные, включая сами свёртки. */
export const DIMENSIONAL_ITEMS_FORMULA_MODES: DimensionalFormula['type'][] = [
  ...DIMENSIONAL_FORMULA_MODES,
  'max',
  'min',
];
