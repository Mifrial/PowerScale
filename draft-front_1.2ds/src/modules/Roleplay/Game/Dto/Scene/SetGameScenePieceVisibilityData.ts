/** Вход `game.sceneSetPieceVisibility`. */
export interface SetGameScenePieceVisibilityData {
  pieceId: number;
  expectedPieceVersion: number;
  isHidden: boolean;
}
