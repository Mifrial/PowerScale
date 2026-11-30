/** Ручка холста: кнопки масштаба и вписывания в экран. */
export interface SceneCanvasHandle {
  fit(): void;
  zoomBy(factor: number): void;
}
