import type { StateFieldRow } from '@/modules/Roleplay/Character/Dto/State/StateFieldRow';

/** Проекция одного кода состояния: эффективные строки и итог числа. */
export interface StateFieldEntry {
  rows: StateFieldRow[];
  total?: number;
}
