import type { GamePhpParticipant } from '@/modules/Roleplay/Game/Dto/GamePhpParticipant';
import type { SceneMovementOpenProcess } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementOpenProcess';
import type { SceneMovementPlan } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPlan';

/** Незаконченное движение: остаток маршрута и версии для следующего хода. */
export interface SceneMovementPending {
  gameId: number;
  battleId: number;
  battleVersion: number;
  sheetVersion: number;
  actor: GamePhpParticipant;
  pieceVersion: number;
  /** Процесс движения, оставленный открытым на границе хода. */
  openProcess?: SceneMovementOpenProcess | null;
  plan: SceneMovementPlan;
}
