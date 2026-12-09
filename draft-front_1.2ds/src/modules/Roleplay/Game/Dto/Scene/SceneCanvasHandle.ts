import type { SceneEffectCue } from '@/modules/Roleplay/Scene/Dto/SceneEffectCue';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';

/** Ручка холста: кнопки масштаба, вписывание в экран, показ точки и эффекты. */
export interface SceneCanvasHandle {
  fit(): void;
  zoomBy(factor: number): void;
  /** Показать точку поля, не меняя масштаб: центрирует, только если она вне кадра. */
  reveal(boardId: number, point: ScenePoint): void;
  /** Сыграть одноразовый эффект в точке поля; промис — когда лист загружен. */
  playEffect(cue: SceneEffectCue): Promise<void>;
}
