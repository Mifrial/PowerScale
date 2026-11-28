import type { SceneSaveSnapshot } from '@/modules/Roleplay/Scene/Dto/SceneSaveSnapshot';

/** Вход `game.sceneSave`. */
export interface SaveGameSceneData {
  sceneId: number;
  expectedGeometryVersion: number;
  scene: SceneSaveSnapshot;
}
