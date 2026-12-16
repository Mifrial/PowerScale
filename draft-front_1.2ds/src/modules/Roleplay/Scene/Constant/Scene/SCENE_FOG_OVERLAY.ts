/** Цвета и размеры слоя тумана войны и воспоминаний. */
export const SCENE_FOG_OVERLAY = {
  unknownColor: 0x020617,
  /** Неизвестная зона глухая: сквозь неё не просвечивают тайлы и мебель. */
  unknownAlpha: 1,
  exploredColor: 0x0f172a,
  exploredAlpha: 0.56,
  memoryFill: 0x64748b,
  memoryFillAlpha: 0.22,
  memoryStroke: 0xcbd5e1,
  memoryStrokeAlpha: 0.6,
  memoryStrokePixels: 2,
  fontSize: 12,
  textColor: 0xe2e8f0,
  labelOffsetRatio: 1.5,
  /** Размытие готового контура поверх кривой, ипари. */
  edgeBlurIpari: 0.4,
  /** Минимальный радиус сглаживания контура маски, ипари. */
  edgeSmoothIpari: 0.5,
  /** Доля клетки маски в радиусе сглаживания (для крупной клетки). */
  edgeSmoothCellFactor: 0.85,
  /** Плотность текстуры маски боя, пикселей на ипари. */
  texturePixelsPerIpari: 24,
  /** Потолок стороны текстуры маски боя, пикселей. */
  textureMaxSide: 2048,
} as const;
