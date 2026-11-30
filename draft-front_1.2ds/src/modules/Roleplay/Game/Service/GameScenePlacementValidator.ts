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
      if (!sceneGeometryService.contains(element.shape, context.point, context.radius)) return false;

      // Стоя на собственной верхушке предмета, фигура не пересекает его тело.
      const spec = this.surfaces.specOf(context.elements, element, context.resolution);
      if (spec.walkable && spec.body !== null && elevation >= spec.body.top) return false;

      const bottom = typeof props.elevation === 'number' ? props.elevation : 0;
      const top = bottom + Math.max(context.bodyHeight, typeof props.height === 'number' ? props.height : 0);

      return top > elevation && bottom < elevation + context.bodyHeight;
    });
  }

  private touchesPiece(
    context: {
      pieces: readonly GamePiece[];
      point: ScenePoint;
      radius: number;
      draggedPieceId: number;
    },
    surfaceLevel: number,
  ): boolean {
    return context.pieces.some((piece) => {
      if (
        piece.id === context.draggedPieceId ||
        !piece.isPlaced ||
        piece.boardId === null ||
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
