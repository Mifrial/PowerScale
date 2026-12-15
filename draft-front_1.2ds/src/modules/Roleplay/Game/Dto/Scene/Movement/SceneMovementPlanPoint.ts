/** Промежуточная точка шага движения: поворот тела между подотрезками. */
export interface SceneMovementPlanPoint {
  x: number;
  y: number;
  surfaceLevel: number;
  /** Взгляд тела, с которым выполняется следующий подотрезок. */
  facing: number;
}
