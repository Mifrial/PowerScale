/** Вход `game.sceneMovePiece`. */
export interface MoveGameScenePieceData {
  pieceId: number;
  expectedPieceVersion: number;
  boardId: number;
  x: number;
  y: number;
  facing?: number;
  surfaceLevel?: number;
  /** Намеренный перенос ведущего вне правил. */
  override?: boolean;
  /** Комментарий ведущего к намеренному переносу. */
  comment?: string;
}
