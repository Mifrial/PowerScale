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

  isValid(context: {
    board: SceneBoard | undefined;
    elements: readonly SceneElement[];
    pieces: readonly GamePiece[];
    point: ScenePoint;
    radius: number;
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

    if (
      point[0] - radius < 0 ||
      point[1] - radius < 0 ||
      point[0] + radius > board.boundWidth ||
      point[1] + radius > board.boundHeight
    ) {
      return false;
    }

    const elevation = this.surfaces.elevationAt(context.elements, point, context.surfaceLevel, context.resolution);
    if (elevation === null) return false;

    if (!context.allowBlockedPlacement && this.touchesObstacle(context, elevation)) return false;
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

  private touchesObstacle(
    context: {
      elements: readonly SceneElement[];
      point: ScenePoint;
      radius: number;
      bodyHeight: number;
      board: SceneBoard | undefined;
      resolution?: number;
    },
    elevation: number,
  ): boolean {
    // Открытый проём вырезает стену так же, как навмеш и сервер: иначе
    // маршрут через открытую дверь кончался бы отказом «пересекает стену».
    if (this.insideOpenPassage(context.elements, context.point, context.radius)) return false;

    return context.elements.some((element) => {
      if (element.boardId !== context.board?.id) return false;
      const props = element.props;
      const blocking =
        element.kind === 'obstacle'
          ? props.blocksMovement !== false
          : element.kind === 'opening' &&
            props.state === 'closed' &&
            GAME_SCENE_BLOCKING_OPENINGS.has(props.kind ?? '');
      if (!blocking) return false;
      if (!sceneGeometryService.circleTouches(element.shape, context.point, context.radius)) return false;

      // Стоя на собственной верхушке предмета, фигура не пересекает его тело.
      const spec = this.surfaces.specOf(context.elements, element, context.resolution);
      if (spec.walkable && spec.body !== null && elevation >= spec.body.top) return false;

      const bottom = typeof props.elevation === 'number' ? props.elevation : 0;
      const top = bottom + Math.max(context.bodyHeight, typeof props.height === 'number' ? props.height : 0);

      return top > elevation && bottom < elevation + context.bodyHeight;
    });
  }

  /** Круг стоит в открытом проёме и проходит сквозь стену. */
  private insideOpenPassage(elements: readonly SceneElement[], point: ScenePoint, radius: number): boolean {
    return elements.some((element) => {
      if (element.kind !== 'opening') return false;
      const props = element.props;
      if ((props.state ?? 'closed') !== 'open' || (props.kind ?? 'door') === 'window') return false;

      return this.passageContains(element.shape, point, radius);
    });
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
