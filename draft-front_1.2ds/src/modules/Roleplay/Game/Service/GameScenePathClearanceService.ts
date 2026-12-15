import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';

/** Круглое тело на уровне: чужая фигура, которую маршрут обходит. */
export interface ScenePathBody {
  boardId: number;
  surfaceLevel: number;
  x: number;
  y: number;
  radius: number;
}

/**
 * Свободен ли прямой отрезок шага от чужих фигур.
 *
 * Фигура — круг: шаг задевает соседа, если прямая между центрами начала и
 * конца проходит ближе суммы радиусов. Касание (ровно сумма) разрешено — так
 * же считают сервер и постановка. Сквозь фигуру ходить нельзя, поэтому такой
 * маршрут не раскладывается на действия, а обход строится только по свободной
 * стороне.
 */
export class GameScenePathClearanceService {
  /** Проверяет отрезок по всем фигурам поля и уровня, кроме самой движимой. */
  clears(input: {
    from: ScenePoint;
    to: ScenePoint;
    boardId: number;
    surfaceLevel: number;
    radius: number;
    pieceId: number;
    pieces: readonly GamePiece[];
  }): boolean {
    const bodies: ScenePathBody[] = [];
    for (const piece of input.pieces) {
      if (
        piece.id === input.pieceId ||
        !piece.isPlaced ||
        piece.boardId === null ||
        piece.boardId !== input.boardId ||
        piece.surfaceLevel !== input.surfaceLevel
      ) {
        continue;
      }
      bodies.push({
        boardId: piece.boardId,
        surfaceLevel: piece.surfaceLevel,
        x: piece.x,
        y: piece.y,
        radius: piece.radius,
      });
    }

    return this.clearsBodies({ ...input, bodies });
  }

  /** То же по готовым телам: маршрут проверяет уже собранный список. */
  clearsBodies(input: {
    from: ScenePoint;
    to: ScenePoint;
    boardId: number;
    surfaceLevel: number;
    radius: number;
    bodies: readonly ScenePathBody[];
  }): boolean {
    for (const body of input.bodies) {
      if (body.boardId !== input.boardId || body.surfaceLevel !== input.surfaceLevel) {
        continue;
      }

      const limit = input.radius + body.radius;
      if (limit <= 0) continue;
      if (this.segmentDistance(input.from, input.to, [body.x, body.y]) < limit - 1e-6) {
        return false;
      }
    }

    return true;
  }

  /** Расстояние от точки до отрезка; вырожденный отрезок — до точки. */
  private segmentDistance(from: ScenePoint, to: ScenePoint, point: ScenePoint): number {
    const dx = to[0] - from[0];
    const dy = to[1] - from[1];
    const length = dx * dx + dy * dy;
    if (length <= 0) {
      return Math.hypot(point[0] - from[0], point[1] - from[1]);
    }

    const t = Math.max(0, Math.min(1, ((point[0] - from[0]) * dx + (point[1] - from[1]) * dy) / length));

    return Math.hypot(point[0] - (from[0] + dx * t), point[1] - (from[1] + dy * t));
  }
}
