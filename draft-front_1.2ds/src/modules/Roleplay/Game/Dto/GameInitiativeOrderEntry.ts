import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Запись порядка из game.rollInitiative. */
export interface GameInitiativeOrderEntry {
  type: 'character' | 'npc';
  id: number;
  /** Имя участника: сервер кладёт его в каждую запись порядка. */
  name?: string;
  difficulty: DimensionalNumberValue | null;
  roll: DimensionalNumberValue | null;
  success: boolean | null;
  rating: number | null;
  faces?: number[];
  adjustedRolls?: number[];
  successes?: number[];
  droppedRolls?: number[];
  dieFaces?: number;
  efficiency?: DimensionalNumberValue;
  label?: string;
}
