import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Строка состояния, которую видит формула. */
export interface StateRowView {
  code: string;
  /** Целое значение (flag — 1). */
  value?: number | null;
  /** Размерное значение вместо value. */
  dimensionalValue?: DimensionalNumberValue | null;
  parameters?: Record<string, unknown>;
  /** Производная проекция, а не stored/runtime строка. */
  derived?: boolean;
}

export interface FormulaContext {
  /** Значения характеристик как размерные числа (база + размерность). */
  characteristicValues: Map<string, DimensionalNumberValue>;
  abilityLevels: Map<string, number>;
  /** Значения параметров текущей способности. undefined — параметра нет, это не ноль. */
  parameterValues?: (code: string) => number | undefined;
  /** База характеристики действия (actionCharacteristic): из action_characteristics профиля оружия; undefined — характеристика персонажа. */
  actionCharacteristicValue?: (
    action: 'strike' | 'throw' | 'shoot',
    characteristic: string,
  ) => DimensionalNumberValue | undefined;
  /** Строки состояний effective-проекции по коду. */
  stateRows?: Map<string, StateRowView[]>;
  /** Итоги number sum/max-состояний по коду. */
  stateTotals?: Map<string, number>;
  /** Текущая строка источника (тик/эффект состояния). */
  stateRow?: StateRowView | null;
  /** Цель state_modify. */
  targetState?: StateRowView | null;
  /** Текущая мана оцениваемого предмета (`item_mana`); вне предмета — 0. */
  itemMana?: number;
}
