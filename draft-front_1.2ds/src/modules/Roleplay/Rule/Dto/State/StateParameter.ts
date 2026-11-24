import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import type { StatePeriodicity } from '@/modules/Roleplay/Rule/Dto/State/Periodicity';

/** Закрытый тип параметра экземпляра состояния. */
export type StateParameterType =
  'int' | 'bool' | 'string' | 'holder' | 'damage_type' | 'periodicity' | 'decay' | 'dimensional' | 'duration';

/** Держатель строки состояния. */
export interface StateHolder {
  kind: string;
  id: number;
}

/** Значение дефолта параметра. */
export type StateParameterValue =
  number | boolean | string | null | StateHolder | StatePeriodicity | StateDecay | DimensionalNumberValue;

/**
 * Схема параметра экземпляра состояния.
 *
 * `value` зарезервировано под значение строки и параметром быть не может.
 * `duration` — зарезервированный код типа `duration`.
 */
export interface StateParameter {
  code: string;
  type: StateParameterType;
  /** Явно заданный дефолт; `null` осмыслен для holder/decay/duration/dimensional. */
  default?: StateParameterValue;
  /** Только для `int`. */
  min?: number;
  /** Только для `int`. */
  max?: number;
  /** Обязателен при создании; не вместе с `default`. */
  required?: boolean;
}
