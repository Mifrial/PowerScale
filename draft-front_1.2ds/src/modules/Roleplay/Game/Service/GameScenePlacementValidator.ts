import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import { GAME_SCENE_BLOCKING_OPENINGS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_BLOCKING_OPENINGS';
import { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import { sceneGeometryService } from '@/modules/Roleplay/Scene/init';

/**
 * Быстрая проверка точки для подсветки во время перетаскивания.
 *
 * Правила повторяют серверный `GameScenePlacement`: границы поля, obstacle и
 * закрытые проёмы, другие фигуры и зону расстановки для игрока. Ответ сервера
 * остаётся авторитетным — здесь только подсказка, куда нельзя встать.
 */
export class GameScenePlacementValidator {
  private readonly surfaces = new GameSceneSurfaceService();

  /** Отфильтрованные препятствия и проёмы на неизменённый набор поля. */
  private readonly preparedCache = new WeakMap<
    readonly SceneElement[],
    Map<
      string,
      {
        obstacles: {
          element: SceneElement;
          bounds: { x: number; y: number; width: number; height: number };
          walkableTop: number | null;
          bottom: number;
          height: number;
        }[];
        passages: SceneElement[];
      }
    >
  >();

  isValid(context: {
    board: SceneBoard | undefined;
    elements: readonly SceneElement[];
    pieces: readonly GamePiece[];
    point: ScenePoint;
    /** Полная база фигуры: границы с другими фигурами и зона постановки. */
    radius: number;
    /** Габарит движения: стены и мебель; без него мир считается по базе. */
    clearanceRadius?: number;
    bodyHeight: number;
    surfaceLevel: number;
    draggedPieceId: number;
    allowBlockedPlacement: boolean;
    canEdit: boolean;
    phase: GameScenePhase;
    resolution?: number;
  }): boolean {
    const { board, point, radius } = context;
    if (board === undefined) return false;
    const worldRadius = context.clearanceRadius ?? radius;

    if (
      point[0] - worldRadius < 0 ||
      point[1] - worldRadius < 0 ||
      point[0] + worldRadius > board.boundWidth ||
      point[1] + worldRadius > board.boundHeight
    ) {
      return false;
    }

    const elevation = this.surfaces.elevationAt(context.elements, point, context.surfaceLevel, context.resolution);
    if (elevation === null) return false;

    if (
      !context.allowBlockedPlacement &&
      this.touchesObstacle(
        this.prepare(context.elements, board.id, context.resolution),
        point,
        worldRadius,
        context.bodyHeight,
        elevation,
      )
    ) {
      return false;
    }
    if (this.touchesPiece(context, context.surfaceLevel)) return false;

    if (!context.canEdit && context.phase === 'preparing') {
      const zones = context.elements.filter(
        (element) => element.boardId === board.id && element.kind === 'deploy_zone',
      );
      if (zones.length === 0 || !zones.some((zone) => this.circleInside(zone.shape, point, radius))) {
        return false;
      }
    }

    return true;
  }

  /**
   * Свободен ли прямой участок движения для габарита `clearanceRadius`.
   *
   * Статичная геометрия проверяется тем же шагом, что серверный свип:
   * не реже радиуса тела. Чужие фигуры проверяет планировщик по базам,
   * поэтому здесь их нет.
   */
  passesSegment(context: {
    board: SceneBoard | undefined;
    elements: readonly SceneElement[];
    from: ScenePoint;
    to: ScenePoint;
    fromLevel: number;
    toLevel: number;
    clearanceRadius: number;
    bodyHeight: number;
    resolution?: number;
  }): boolean {
    const { board, from, to } = context;
    if (board === undefined) return false;
    const prepared = this.prepare(context.elements, board.id, context.resolution);
    const radius = Math.max(1, Math.round(context.clearanceRadius));
    const distance = Math.hypot(to[0] - from[0], to[1] - from[1]);
    // Подъём на предмет игнорирует его тело на всём шаге, как сервер: иначе
    // центр фигуры ещё на полу задевает столб мебели до входа на верхушку.
    let ignoreObstacleId: number | null = null;
    if (context.toLevel > context.fromLevel) {
      ignoreObstacleId = this.surfaces.elementAt(context.elements, to, context.toLevel, context.resolution)?.id ?? null;
    } else if (context.toLevel < context.fromLevel) {
      ignoreObstacleId =
        this.surfaces.elementAt(context.elements, from, context.fromLevel, context.resolution)?.id ?? null;
    }
    const count = Math.max(1, Math.ceil(distance / radius));
    let previousX = Number.NaN;
    let previousY = Number.NaN;
    for (let index = 0; index <= count; index += 1) {
      const x = Math.round(from[0] + ((to[0] - from[0]) * index) / count);
      const y = Math.round(from[1] + ((to[1] - from[1]) * index) / count);
      if (x === previousX && y === previousY) continue;
      previousX = x;
      previousY = y;
      let level = context.fromLevel;
      if (index > 0 && context.toLevel > context.fromLevel) {
        if (this.surfaces.elevationAt(context.elements, [x, y], context.toLevel, context.resolution) !== null) {
          level = context.toLevel;
        }
      } else if (index > 0 && context.toLevel < context.fromLevel) {
        if (this.surfaces.elevationAt(context.elements, [x, y], context.fromLevel, context.resolution) === null) {
          level = context.toLevel;
        }
      }
      if (x - radius < 0 || y - radius < 0 || x + radius > board.boundWidth || y + radius > board.boundHeight) {
        return false;
      }
      const elevation = this.surfaces.elevationAt(context.elements, [x, y], level, context.resolution);
      if (elevation === null) return false;
      if (this.touchesObstacle(prepared, [x, y], radius, context.bodyHeight, elevation, ignoreObstacleId)) {
        return false;
      }
    }

    return true;
  }

  /** Готовит препятствия и проёмы поля к многократной проверке точек. */
  private prepare(
    elements: readonly SceneElement[],
    boardId: number,
    resolution = 64,
  ): {
    obstacles: {
      element: SceneElement;
      bounds: { x: number; y: number; width: number; height: number };
      walkableTop: number | null;
      bottom: number;
      height: number;
    }[];
    passages: SceneElement[];
  } {
    let byKey = this.preparedCache.get(elements);
    if (byKey === undefined) {
      byKey = new Map();
      this.preparedCache.set(elements, byKey);
    }
    const key = `${boardId}:${resolution}`;
    const cached = byKey.get(key);
    if (cached !== undefined) return cached;

    const obstacles: {
      element: SceneElement;
      bounds: { x: number; y: number; width: number; height: number };
      walkableTop: number | null;
      bottom: number;
      height: number;
    }[] = [];
    const passages: SceneElement[] = [];
    for (const element of elements) {
      if (element.boardId !== boardId) continue;
      if (element.kind === 'opening') {
        const props = element.props;
        if ((props.state ?? 'closed') === 'open' && (props.kind ?? 'door') !== 'window') passages.push(element);
      }
      const props = element.props;
      const blocking =
        element.kind === 'obstacle'
          ? props.blocksMovement !== false
          : element.kind === 'opening' &&
            props.state === 'closed' &&
            GAME_SCENE_BLOCKING_OPENINGS.has(props.kind ?? '');
      if (!blocking) continue;

      const spec = this.surfaces.specOf(elements, element, resolution);
      obstacles.push({
        element,
        bounds: sceneGeometryService.bounds(element.shape),
        walkableTop: spec.walkable && spec.body !== null ? spec.body.top : null,
        bottom: typeof props.elevation === 'number' ? props.elevation : 0,
        height: typeof props.height === 'number' ? props.height : 0,
      });
    }
    const prepared = { obstacles, passages };
    byKey.set(key, prepared);

    return prepared;
  }

  private touchesObstacle(
    prepared: {
      obstacles: {
        element: SceneElement;
        bounds: { x: number; y: number; width: number; height: number };
        walkableTop: number | null;
        bottom: number;
        height: number;
      }[];
      passages: SceneElement[];
    },
    point: ScenePoint,
    radius: number,
    bodyHeight: number,
    elevation: number,
    ignoreObstacleId: number | null = null,
  ): boolean {
    // Открытый проём вырезает стену так же, как навмеш и сервер: иначе
    // маршрут через открытую дверь кончался бы отказом «пересекает стену».
    if (prepared.passages.some((element) => this.passageContains(element.shape, point, radius))) return false;

    for (const obstacle of prepared.obstacles) {
      if (obstacle.element.id === ignoreObstacleId) continue;
      const bounds = obstacle.bounds;
      if (
        point[0] + radius < bounds.x ||
        point[0] - radius > bounds.x + bounds.width ||
        point[1] + radius < bounds.y ||
        point[1] - radius > bounds.y + bounds.height
      ) {
        continue;
      }
      if (!sceneGeometryService.circleTouches(obstacle.element.shape, point, radius)) continue;

      // Стоя на собственной верхушке предмета, фигура не пересекает его тело.
      if (obstacle.walkableTop !== null && elevation >= obstacle.walkableTop) continue;

      const top = obstacle.bottom + Math.max(bodyHeight, obstacle.height);
      if (top > elevation && obstacle.bottom < elevation + bodyHeight) return true;
    }

    return false;
  }

  /** Круг помещается в контур проёма с запасом на тело. */
  private passageContains(shape: SceneShape, point: ScenePoint, radius: number): boolean {
    if (shape.type === 'rect') {
      return (
        point[0] >= shape.x - radius &&
        point[1] >= shape.y - radius &&
        point[0] <= shape.x + shape.w + radius &&
        point[1] <= shape.y + shape.h + radius
      );
    }

    if (shape.type === 'wall') {
      const half = shape.width / 2 + radius;
      for (let index = 1; index < shape.points.length; index += 1) {
        const start = shape.points[index - 1];
        const end = shape.points[index];
        const dx = end[0] - start[0];
        const dy = end[1] - start[1];
        const length = Math.hypot(dx, dy);
        if (length <= 1e-9) continue;
        const along = ((point[0] - start[0]) * dx + (point[1] - start[1]) * dy) / length;
        if (along < -radius || along > length + radius) continue;
        if (Math.abs((point[0] - start[0]) * dy - (point[1] - start[1]) * dx) / length <= half) return true;
      }

      return false;
    }

    if (shape.type === 'circle') {
      return Math.hypot(point[0] - shape.cx, point[1] - shape.cy) <= shape.r + radius;
    }

    return shape.type === 'polygon' && sceneGeometryService.contains(shape, point, 0);
  }

  private touchesPiece(
    context: {
      pieces: readonly GamePiece[];
      point: ScenePoint;
      radius: number;
      draggedPieceId: number;
      board: SceneBoard | undefined;
    },
    surfaceLevel: number,
  ): boolean {
    return context.pieces.some((piece) => {
      if (
        piece.id === context.draggedPieceId ||
        !piece.isPlaced ||
        piece.boardId === null ||
        piece.boardId !== context.board?.id ||
        piece.surfaceLevel !== surfaceLevel
      ) {
        return false;
      }

      return Math.hypot(piece.x - context.point[0], piece.y - context.point[1]) < piece.radius + context.radius;
    });
  }

  private circleInside(shape: SceneShape, point: ScenePoint, radius: number): boolean {
    if (shape.type === 'circle') {
      return Math.hypot(point[0] - shape.cx, point[1] - shape.cy) + radius <= shape.r;
    }

    if (shape.type === 'rect') {
      return (
        point[0] - radius >= shape.x &&
        point[0] + radius <= shape.x + shape.w &&
        point[1] - radius >= shape.y &&
        point[1] + radius <= shape.y + shape.h
      );
    }

    const sides: ScenePoint[] = [
      [point[0] - radius, point[1]],
      [point[0] + radius, point[1]],
      [point[0], point[1] - radius],
      [point[0], point[1] + radius],
    ];

    return sides.every((side) => sceneGeometryService.contains(shape, side, 0));
  }
}
