import type { RaceHeight } from '@/modules/Roleplay/Rule/Dto/Race/RaceHeight';

/** Раса в модели редактора. */
export interface EditorRace {
  ruleCode: string | null;
  name: string | null;
  /** Стоимость расы в ОС (отрицательная = даёт ОС). */
  costOs: number;
  /** Диапазон роста расы; null/undefined — диапазон не задан. */
  height?: RaceHeight | null;
}
