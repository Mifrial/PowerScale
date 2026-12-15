import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import { GameSceneStrikeMetricService } from '@/modules/Roleplay/Game/Service/GameSceneStrikeMetricService';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';

/**
 * Притягивание точки перетаскивания к контакту с ближайшей фигурой.
 *
 * Сетка и координаты целые, поэтому ровно на окружность контакта попасть
 * нельзя. Если край в пределах контактной зоны, сервис ищет соседнюю целую
 * точку без пересечения фигур — она и даёт дистанцию ноль.
 */
export class GameSceneContactSnapService {
  private readonly metric = new GameSceneStrikeMetricService();

  /** Точка контакта или null, если притягивать не к чему. */
  snap(input: {
    point: ScenePoint;
    boardId: number;
    surfaceLevel: number;
    draggedPieceId: number;
    radius: number;
    pieces: readonly GamePiece[];
    resolution: number;
    isValid: (point: ScenePoint) => boolean;
  }): ScenePoint | null {
    const band = this.metric.getBandUnits(input.resolution);
    const ring = this.ringPieces(input, band);

    for (const entry of ring) {
      const limit = input.radius + entry.target.radius;
      const unitX = entry.deltaX / entry.center;
      const unitY = entry.deltaY / entry.center;
      const ideal: ScenePoint = [entry.target.x + unitX * limit, entry.target.y + unitY * limit];
      const point = this.findContactPoint(ideal, entry.target, limit, band, input.isValid);
      if (point !== null) {
        return point;
      }
    }

    return null;
  }

  /**
   * Фигуры, чей край попал в контактную зону, от ближайшего кольца.
   *
   * @param input Входные данные притягивания.
   * @param band Контактная зона в единицах сцены.
   *
   * @returns Кандидаты с направлением и расстоянием до кольца.
   */
  private ringPieces(
    input: {
      point: ScenePoint;
      boardId: number;
      surfaceLevel: number;
      draggedPieceId: number;
      radius: number;
      pieces: readonly GamePiece[];
    },
    band: number,
  ): { target: GamePiece; center: number; deltaX: number; deltaY: number; ringDistance: number }[] {
    const ring: { target: GamePiece; center: number; deltaX: number; deltaY: number; ringDistance: number }[] = [];

    for (const target of input.pieces) {
      if (target.id === input.draggedPieceId || !target.isPlaced || target.actorKind === null) {
        continue;
      }
      if (target.boardId !== input.boardId || target.surfaceLevel !== input.surfaceLevel) {
        continue;
      }

      const deltaX = input.point[0] - target.x;
      const deltaY = input.point[1] - target.y;
      const center = Math.hypot(deltaX, deltaY);
      if (center < 1e-6) {
        continue;
      }

      const ringDistance = Math.abs(center - input.radius - target.radius);
      if (ringDistance > band) {
        continue;
      }

      ring.push({ target, center, deltaX, deltaY, ringDistance });
    }

    return ring.sort((first, second) => first.ringDistance - second.ringDistance);
  }

  /**
   * Ближайшая целая точка контакта вокруг идеальной.
   *
   * @param ideal Идеальная точка на окружности контакта.
   * @param target Фигура, к которой притягиваем.
   * @param limit Сумма радиусов.
   * @param band Контактная зона.
   * @param isValid Проверка точки сценой.
   *
   * @returns Точка или null, если валидной нет.
   */
  private findContactPoint(
    ideal: ScenePoint,
    target: GamePiece,
    limit: number,
    band: number,
    isValid: (point: ScenePoint) => boolean,
  ): ScenePoint | null {
    const originX = Math.round(ideal[0]);
    const originY = Math.round(ideal[1]);
    const candidates: { point: ScenePoint; score: number }[] = [];

    for (let offsetX = -2; offsetX <= 2; offsetX += 1) {
      for (let offsetY = -2; offsetY <= 2; offsetY += 1) {
        const point: ScenePoint = [originX + offsetX, originY + offsetY];
        const edge = Math.hypot(point[0] - target.x, point[1] - target.y) - limit;
        if (edge < 0 || Math.round(edge) >= band) {
          continue;
        }

        candidates.push({ point, score: (point[0] - ideal[0]) ** 2 + (point[1] - ideal[1]) ** 2 });
      }
    }

    candidates.sort((first, second) => first.score - second.score);
    for (const candidate of candidates) {
      if (isValid(candidate.point)) {
        return candidate.point;
      }
    }

    return null;
  }
}
