/** Точка двухшагового движения фигуры: первый клик ставит, второй подтверждает. */
export interface GameSceneMoveTarget {
  boardId: number;
  x: number;
  y: number;
  surfaceLevel: number;
  invalid: boolean;
}
