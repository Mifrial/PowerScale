import type { StateModify } from '@/modules/Roleplay/Rule/Dto/State/StateModify';

/**
 * Один пассивный `state_modify` с контекстом источника: строка состояния или
 * грант способности. `units` — сырое значение строки или уровень блока гранта.
 */
export interface StateModifierSource {
  modify: StateModify;
  sourceCode: string;
  units: number;
  parameters: Record<string, number>;
}
