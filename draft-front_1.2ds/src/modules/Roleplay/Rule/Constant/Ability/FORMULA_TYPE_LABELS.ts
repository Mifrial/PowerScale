import type { Formula } from '@/modules/Roleplay/Rule/Dto/Ability/Formula';

/** Подписи типов формулы в FormulaInput. `actionCharacteristic` — то же «От характеристики», что и `characteristic`. */
export const FORMULA_TYPE_LABELS: Partial<Record<Formula['type'], string>> = {
  fixed: 'Число',
  characteristic: 'От характеристики',
  actionCharacteristic: 'От характеристики',
  ability_level: 'Уровень способности',
  dimensional: 'Размерное число',
  literal: 'Точное значение',
  parameter: 'Параметр',
  parameter_floor_div: 'Параметр / N (целая часть)',
  to_scalar: 'Значение размерного числа',
  characteristic_size: 'Размер характеристики',
  characteristic_size_positive: 'Положительный размер характеристики',
  characteristic_size_gap: 'Разница размеров',
  max: 'Наибольшее из',
  min: 'Наименьшее из',
};
