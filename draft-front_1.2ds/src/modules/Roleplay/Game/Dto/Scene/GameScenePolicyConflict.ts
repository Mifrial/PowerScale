/** Причина, мешающая фигуре двигаться в проверяемой сцене. */
export interface GameScenePolicyConflict {
  pieceId: number;
  label: string;
  code: 'out_of_board' | 'no_surface' | 'obstacle' | 'piece_overlap' | 'deploy_zone';
  x: number;
  y: number;
}
