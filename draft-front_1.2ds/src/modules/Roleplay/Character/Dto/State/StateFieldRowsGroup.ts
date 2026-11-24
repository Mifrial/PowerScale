import type { StateFieldRow } from '@/modules/Roleplay/Character/Dto/State/StateFieldRow';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';

/** Эффективные строки одного кода состояния и итог числа. */
export interface StateFieldRowsGroup {
  spec: StateSpec;
  total: number | null;
  rows: StateFieldRow[];
}
