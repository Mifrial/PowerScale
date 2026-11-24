import type { StateFieldOperation } from '@/modules/Roleplay/Character/Dto/State/StateFieldOperation';

/**
 * Цепочка операций одного поля: общая для `sum`/`max`-цели и по строкам
 * `independent`-цели.
 */
export interface StateFieldChain {
  default: StateFieldOperation[];
  rows: Record<string, StateFieldOperation[]>;
}
