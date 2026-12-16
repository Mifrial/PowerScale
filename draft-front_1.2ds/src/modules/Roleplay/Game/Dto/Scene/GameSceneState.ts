import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Состояние игровой сцены без геометрии. */
export interface GameSceneState {
  sceneId: number;
  gameId: number;
  status: GameScenePhase;
  stateVersion: number;
  geometryVersion: number;
  isCurrent: boolean;
  isEnabled: boolean;
  fogEnabled?: boolean;
  fogUnknownZone?: boolean;
  canEdit: boolean;
}
