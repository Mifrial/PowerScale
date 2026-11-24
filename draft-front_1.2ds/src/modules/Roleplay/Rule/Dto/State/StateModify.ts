import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';

/** Цель пассивного модификатора состояния. */
export type StateModifyTarget = 'period' | 'value' | 'damage' | 'decay';

/** Операция пассивного модификатора. */
export type StateModifyOperation = 'multiply' | 'divide' | 'add' | 'subtract' | 'set';

/**
 * Пассивный модификатор состояния: одна форма для эффекта состояния и гранта.
 * `value` отсутствует только у `target: decay` с `operation: set`.
 */
export interface StateModify {
  target_state_code: string;
  target: StateModifyTarget;
  operation: StateModifyOperation;
  value?: ScalarFormula;
  /**
   * У эффекта состояния — множитель сырого значения строки источника,
   * у гранта — уровень выбранного экземпляра способности.
   */
  per_unit?: boolean;
  /** Метка источника (например, from-appearance), не код правила. */
  source_code?: string;
  /** Новое затухание; только для target decay + operation set. */
  decay?: StateDecay;
}
