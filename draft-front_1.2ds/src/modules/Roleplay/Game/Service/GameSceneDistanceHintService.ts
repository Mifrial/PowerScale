import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import { GameSceneStrikeMetricService } from '@/modules/Roleplay/Game/Service/GameSceneStrikeMetricService';
import type { SceneDistanceHint } from '@/modules/Roleplay/Scene/Dto/SceneDistanceHint';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';

/**
 * Подписи дистанции до ближайших фигур у маркера движения.
 *
 * Показывает те же единицы, что и окно удара, поэтому игрок видит, попадёт ли
 * он в досягаемость, ещё до подтверждения шага.
 */
export class GameSceneDistanceHintService {
  private readonly metric = new GameSceneStrikeMetricService();

  /** До трёх ближайших фигур в радиусе двух ипари. */
  getHints(input: {
    point: ScenePoint;
    boardId: number;
    surfaceLevel: number;
    draggedPieceId: number;
    radius: number;
    pieces: readonly GamePiece[];
    resolution: number;
    limit?: number;
    maxIpari?: number;
  }): SceneDistanceHint[] {
    const limit = input.limit ?? 3;
    const maxUnits = (input.maxIpari ?? 2) * input.resolution;
    const rows: { target: GamePiece; edge: number; text: string; contact: boolean }[] = [];

    for (const target of input.pieces) {
      if (target.id === input.draggedPieceId || !target.isPlaced || target.actorKind === null) {
        continue;
      }
      if (target.boardId !== input.boardId || target.surfaceLevel !== input.surfaceLevel) {
        continue;
      }

      const center = Math.hypot(input.point[0] - target.x, input.point[1] - target.y);
      const edge = Math.max(0, center - input.radius - target.radius);
      if (edge > maxUnits) {
        continue;
      }

      const units = this.metric.getUnits(edge, input.resolution);
      rows.push({
        target,
        edge,
        text: this.formatDistance(units, input.resolution),
        contact: units === 0,
      });
    }

    return rows
      .sort((first, second) => first.edge - second.edge)
      .slice(0, limit)
      .map((row) => ({
        boardId: input.boardId,
        x: row.target.x,
        y: row.target.y,
        radius: row.target.radius,
        text: row.text,
        contact: row.contact,
      }));
  }

  /**
   * Короткая подпись дистанции без длинного хвоста размерного числа.
   *
   * @param units Единицы сцены.
   * @param resolution Разрешение локации.
   *
   * @returns Подпись в ипари.
   */
  private formatDistance(units: number, resolution: number): string {
    return String(Number((units / resolution).toFixed(2)));
  }
}
