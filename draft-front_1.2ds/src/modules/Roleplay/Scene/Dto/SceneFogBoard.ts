/** Маска тумана одного поля: клетки в base64, по биту на клетку. */
export interface SceneFogBoard {
  boardId: number;
  width: number;
  height: number;
  /** Размер клетки в единицах сцены. */
  cell: number;
  /** Видимые сейчас клетки. */
  visible: string;
  /** Разведанные клетки. */
  explored: string;
}
