import type { SceneMovementOpenProcess } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementOpenProcess';
import type { GameMovementResolution } from '@/modules/Roleplay/Game/Dto/GameMovementResolution';

/** Итог пошагового исполнения плана движения. */
export interface SceneMovementExecutionResult {
  status: 'completed' | 'interrupted' | 'stopped';
  /** Сколько действий выполнено. */
  executed: number;
  /** Сколько действий осталось до конца плана. */
  remaining: number;
  battleVersion: number;
  sheetVersion: number;
  pieceVersion: number;
  /** Последняя применённая позиция фигуры для локального патча карты. */
  piece: GameMovementResolution['piece'] | null;
  /** Открытый процесс, который продолжит следующий ход. */
  process: SceneMovementOpenProcess | null;
}
