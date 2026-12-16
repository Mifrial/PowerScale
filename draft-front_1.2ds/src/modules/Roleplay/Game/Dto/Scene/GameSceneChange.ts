import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Дескриптор изменений сцены из SSE. */
export interface GameSceneChange {
  sceneId: number;
  geometryVersion: number;
  stateVersion: number;
  phase: GameScenePhase;
  changed: {
    pieces: number[];
    removed: number[];
    geometry: boolean;
    phase: boolean;
    roster: boolean;
    current: boolean;
    policy: boolean;
    fog: boolean;
  };
}
