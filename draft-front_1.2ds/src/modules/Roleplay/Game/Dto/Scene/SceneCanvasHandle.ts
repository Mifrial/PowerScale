import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';

/** Ручка холста: кнопки масштаба, вписывание в экран и показ точки. */
export interface SceneCanvasHandle {
  fit(): void;
  zoomBy(factor: number): void;
  /** Показать точку поля, не меняя масштаб: центрирует, только если она вне кадра. */
  reveal(boardId: number, point: ScenePoint): void;
}
