import type { GamePhpParticipant } from '@/modules/Roleplay/Game/Dto/GamePhpParticipant';
import type { SceneMovementOpenProcess } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementOpenProcess';
import type { SceneMovementPlan } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlan';

/** Вход пошагового исполнителя движения. */
export interface SceneMovementExecuteInput {
  gameId: number;
  battleId: number;
  battleVersion: number;
  sheetVersion: number;
  actor: GamePhpParticipant;
  /** Версия фигуры до первого шага. */
  pieceVersion: number;
  /** Процесс, открытый в прошлом ходу. */
  openProcess?: SceneMovementOpenProcess | null;
  plan: SceneMovementPlan;
  /** Остановиться на границе первого хода. */
  stopAtTurnEnd: boolean;
  /** На остановке закрыть процесс движения. */
  closeProcessOnStop: boolean;
}
