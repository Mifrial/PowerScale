import type { StateFieldChain } from '@/modules/Roleplay/Character/Dto/State/StateFieldChain';
import type { StateFieldOperation } from '@/modules/Roleplay/Character/Dto/State/StateFieldOperation';
import type { StateModifyTarget } from '@/modules/Roleplay/Rule/Dto/State/StateModify';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';

/**
 * Зафиксированный план `state_modify` первого прохода: формулы не
 * пересчитываются, меняются только базы при повторной проекции.
 */
export interface StateFieldPlan {
  specs: Map<string, StateSpec>;
  operations: Map<string, Map<StateModifyTarget, StateFieldChain>>;
  damageChains: Map<string, StateFieldOperation[]>;
}
