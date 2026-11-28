import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Вход `game.sceneSetPhase`. */
export interface SetGameScenePhaseData {
  sceneId: number;
  expectedStateVersion: number;
  phase: GameScenePhase;
}
