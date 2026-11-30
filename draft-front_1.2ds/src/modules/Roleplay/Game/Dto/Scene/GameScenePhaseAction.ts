import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Кнопка перехода фазы в панели сцены. */
export interface GameScenePhaseAction {
  phase: GameScenePhase;
  label: string;
  color?: string;
}
