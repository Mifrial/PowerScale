import type { GameSceneChangeRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneChangeRequest';

/** Публичные действия рабочей области сцены, доступные оболочке через ref. */
export interface GameSceneWorkspaceHandle {
  requestSceneChange: (request: GameSceneChangeRequest) => void;
  toggleRoof: () => void;
}
