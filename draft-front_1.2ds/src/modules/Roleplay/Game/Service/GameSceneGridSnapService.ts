import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';

/** Привязка фигуры к сетке активного поля сцены. */
export class GameSceneGridSnapService {
  /** Возвращает точку, привязанную к шагу сетки; без сетки — исходную. */
  snap(board: SceneBoard | undefined, enabled: boolean, point: ScenePoint): ScenePoint {
    if (!enabled || board === undefined) return point;
    const step = board.gridStep;
    if (step <= 0) return point;

    const x = Math.max(0, Math.min(board.boundWidth, Math.round(point[0] / step) * step));
    const y = Math.max(0, Math.min(board.boundHeight, Math.round(point[1] / step) * step));

    return [x, y];
  }
}
