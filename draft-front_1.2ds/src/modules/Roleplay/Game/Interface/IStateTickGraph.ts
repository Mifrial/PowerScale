import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';

/** Топологический порядок тиков состояний. */
export interface IStateTickGraph {
  order(specs: Record<string, StateSpec>): string[];
}
