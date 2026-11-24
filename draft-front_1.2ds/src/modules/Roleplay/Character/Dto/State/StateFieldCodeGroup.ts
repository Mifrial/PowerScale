import type { StateFieldRow } from '@/modules/Roleplay/Character/Dto/State/StateFieldRow';
import type { StateSpec } from '@/modules/Roleplay/Rule/Dto/State/StateSpec';

/** Сырые строки листа одного кода состояния. */
export interface StateFieldCodeGroup {
  spec: StateSpec;
  rows: StateFieldRow[];
}
