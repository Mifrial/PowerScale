/** Патч набора моделек; отсутствующий ключ не меняется. */
export interface StandeeUpdateRequest {
  title?: string;
  sortOrder?: number;
  isActive?: boolean;
  isListed?: boolean;
  canvasWidth?: number;
  canvasHeight?: number;
  anchorX?: number;
  anchorY?: number;
  designHeight?: number;
  /** Сдвиг всего набора по X, пиксели холста. */
  offsetX?: number;
  /** Сдвиг всего набора по Y, пиксели холста. */
  offsetY?: number;
  /** Масштаб всего набора, проценты. */
  scale?: number;
}
