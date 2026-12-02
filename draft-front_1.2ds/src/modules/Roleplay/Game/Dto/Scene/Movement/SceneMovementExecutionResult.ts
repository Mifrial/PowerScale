import type { SceneMovementOpenProcess } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementOpenProcess';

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
  /** Открытый процесс, который продолжит следующий ход. */
  process: SceneMovementOpenProcess | null;
}
