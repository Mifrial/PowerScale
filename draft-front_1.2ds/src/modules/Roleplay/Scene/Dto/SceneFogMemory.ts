/** Воспоминание о последнем увиденном месте фигуры. */
export interface SceneFogMemory {
  pieceId: number;
  label: string;
  boardId: number;
  x: number;
  y: number;
  radius: number;
}
