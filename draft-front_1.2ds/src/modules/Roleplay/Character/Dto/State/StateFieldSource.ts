import type { StateFieldRow } from '@/modules/Roleplay/Character/Dto/State/StateFieldRow';
import type { StateModify } from '@/modules/Roleplay/Rule/Dto/State/StateModify';

/**
 * Источник `state_modify` на момент прохода: строка состояния (с её units и
 * параметрами) или грант способности без строки.
 */
export interface StateFieldSource {
  modify: StateModify;
  row: StateFieldRow | null;
  units: number;
  parameters: Record<string, number>;
}
