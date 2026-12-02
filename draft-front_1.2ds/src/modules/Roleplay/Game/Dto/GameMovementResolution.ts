/** Итог одного шага движения или поворота из game.runAction. */
export interface GameMovementResolution {
  status: 'completed' | 'interrupted';
  traversedDistance: { base: number; size: number };
  piece: {
    id: number;
    version: number;
    label: string;
    boardId: number | null;
    x: number | null;
    y: number | null;
    surfaceLevel: number;
    facing: number;
    isPlaced: boolean;
  };
  currentSpeed: {
    direction: string | null;
    stepsPerActionPoint: number;
  };
  availableActionPoints: number | null;
}
