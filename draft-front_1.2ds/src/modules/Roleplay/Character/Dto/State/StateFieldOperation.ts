import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';
import type { StateModifyOperation } from '@/modules/Roleplay/Rule/Dto/State/StateModify';

/** Одна операция цепочки `state_modify` в проекции полей. */
export interface StateFieldOperation {
  operation: StateModifyOperation;
  value: number;
  /** Новое затухание; только для `set` цели `decay`. */
  decay?: StateDecay;
}
