/** Вход `game.sceneSetGridOptions`. */
export interface SetGameSceneGridOptionsData {
  sceneId: number;
  expectedStateVersion: number;
  showGrid: boolean;
  snapToGrid: boolean;
}
