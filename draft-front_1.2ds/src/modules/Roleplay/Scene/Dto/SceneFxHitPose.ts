/** Поза цели в момент попадания: смещение, вспышка и сжатие. */
export interface SceneFxHitPose {
  /** Дрожь по экрану, пиксели. */
  shakeX: number;
  shakeY: number;
  /** Толчок от точки удара, единицы сцены. */
  pushX: number;
  pushY: number;
  /** Доля вспышки фигуры, 0..1. */
  flash: number;
  /** Доля сплющивания по вертикали, 0..1. */
  squash: number;
}
