import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Ступень табличной цены параметра: значение (размерное) и его стоимость в ОС. */
export interface EditorParameterStep {
  value: DimensionalNumberValue;
  cost: number;
}

/** Параметр «X» покупки способности в модели редактора: диапазон и текущее значение. */
export interface EditorAbilityParameter {
  code: string;
  label: string;
  /** Подпись параметра из экземпляра правила. */
  description?: string;
  /** Текущее значение (из выбора персонажа или расы/дефолта); 0 = не взята. */
  value: DimensionalNumberValue;
  min: DimensionalNumberValue;
  /** Эффективный максимум для обычной зоны: min(максимум спеки, потолок расы). */
  max: DimensionalNumberValue;
  /** Максимум для зоны с purchase_extension: максимум спеки без расового потолка. */
  unrestrictedMax: DimensionalNumberValue;
  /** Потолок расы без продлений — чтобы шаг отличал X=cap от X=cap+extra. */
  raceCap?: DimensionalNumberValue;
  /** Стоимость за единицу параметра (из os-зоны kind 'parameter'). */
  perUnit: number;
  /** Цена единицы продления из активного гранта purchase_extension (если есть). */
  extensionUnitCost?: number;
  /** Таблица цен по значению параметра (из os-зоны kind 'parameter_table'); ключи — toString() значений. */
  costs?: Record<string, number>;
  /** Доступные ступени табличной цены в порядке возрастания (для matrix-выбора). */
  steps: EditorParameterStep[];
  /** Потолок расы задан (имя способности показывает «до N»). */
  cappedByRace: boolean;
  /** Бесплатное автоматическое значение расы (докупка сверх него); 0 = нет. */
  freeValue: number;
  /** Табличная цена бесплатной ступени расы (parameter_table); ступени ниже неё недоступны, стоимость остальных инкрементальна. 0 = нет. */
  freeStepCost: number;
}
