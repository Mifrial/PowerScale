/** Положение фигуры на поле для планировщика движения. */
export interface SceneMovementPose {
  boardId: number;
  x: number;
  y: number;
  surfaceLevel: number;
  /** Абсолютный взгляд в градусах, 0..359. */
  facing: number;
}
