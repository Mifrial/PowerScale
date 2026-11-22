import type { SceneDraft } from '@/modules/Roleplay/Scene/Dto/SceneDraft';
import type { SceneDraftElement } from '@/modules/Roleplay/Scene/Dto/SceneDraftElement';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import { SCENE_STAIRS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_STAIRS';
import { SceneDraftMapper } from '@/modules/Roleplay/Scene/Service/SceneDraftMapper';
import { SceneFloorPlanService } from '@/modules/Roleplay/Scene/Service/SceneFloorPlanService';
import { sceneRotation } from '@/modules/Roleplay/Scene/Service/SceneRotation';

interface TransitionRect {
  role: 'lower' | 'upper' | 'well';
  boardId: number;
  x: number;
  y: number;
  w: number;
  h: number;
}

/**
 * Технические элементы перехода лестницы между полями.
 *
 * Автору достаточно нарисовать марш и указать поле, на которое он ведёт:
 * площадки на обоих полях и колодец в плите создаются из геометрии марша и
 * следуют за ним при редактировании. Навигация и рендер по-прежнему видят
 * обычные `opening`-элементы — контракт данных не меняется.
 */
export class SceneStairsTransitionService {
  private readonly floors = new SceneFloorPlanService();

  private readonly mapper = new SceneDraftMapper();

  /** Пересоздаёт спутников у всех лестниц с целевым полем. */
  sync(draft: SceneDraft, allocateId: () => number): void {
    const model = this.viewModel(draft);
    const generated = draft.elements.filter((element) => element.props.generatedByStairs !== undefined);
    const kept = new Set<number>();
    const added: SceneDraftElement[] = [];

    for (const stairs of draft.elements) {
      if (stairs.kind !== 'support' || stairs.props.kind !== 'stairs' || stairs.targetBoardId === null) {
        continue;
      }

      const rects = this.rectsOf(draft, model, stairs);
      if (rects === null) {
        continue;
      }

      for (const rect of rects) {
        const existing = generated.find(
          (element) =>
            element.props.generatedByStairs === stairs.id &&
            element.props.stairsTransitionRole === rect.role &&
            element.boardId === rect.boardId,
        );
        if (existing !== undefined) {
          existing.shape = { type: 'rect', x: rect.x, y: rect.y, w: rect.w, h: rect.h };
          existing.targetBoardId =
            rect.role === 'lower' ? stairs.targetBoardId : rect.role === 'upper' ? stairs.boardId : null;
          kept.add(existing.id);
          continue;
        }

        const element: SceneDraftElement = {
          id: allocateId(),
          boardId: rect.boardId,
          kind: 'opening',
          shape: { type: 'rect', x: rect.x, y: rect.y, w: rect.w, h: rect.h },
          props: this.propsOf(rect.role, stairs.id),
          sortOrder: stairs.sortOrder + 1,
          targetBoardId: rect.role === 'lower' ? stairs.targetBoardId : rect.role === 'upper' ? stairs.boardId : null,
          assetPublicId: null,
          assetContentBox: null,
        };
        added.push(element);
        kept.add(element.id);
      }
    }

    draft.elements = [
      ...draft.elements.filter((element) => element.props.generatedByStairs === undefined || kept.has(element.id)),
      ...added,
    ];
  }

  /** Модель рендера для преобразований полей. */
  private viewModel(draft: SceneDraft): SceneRenderModel {
    return {
      activeBoardId: draft.activeBoardId ?? 0,
      resolution: draft.resolution,
      boards: this.mapper.toViewBoards(draft.boards),
      elements: this.mapper.toViewElements(draft.elements),
      enclosures: this.mapper.toViewEnclosures(draft.enclosures),
      selection: [],
      mode: 'edit',
    };
  }

  /**
   * Прямоугольники площадок и колодца в координатах своих полей.
   *
   * Верхняя площадка ставится на твёрдом полу ЗА верхним торцом марша, а не
   * над ступенями: над маршем остаётся только колодец, и актор сходит с
   * последней ступени сразу на пол. Нижняя площадка — техническая пара на
   * нижнем поле. Обе площадки строятся из одного мирового прямоугольника,
   * поэтому их центры совпадают и пары находятся без подгонки вручную.
   */
  private rectsOf(draft: SceneDraft, model: SceneRenderModel, stairs: SceneDraftElement): TransitionRect[] | null {
    if (stairs.shape.type !== 'rect') {
      return null;
    }

    const targetBoardId = stairs.targetBoardId;
    if (targetBoardId === null) {
      return null;
    }

    const enclosure = draft.enclosures.find(
      (item) => item.parentBoardId === stairs.boardId && item.childBoardId === targetBoardId,
    );
    if (enclosure === undefined) {
      return null;
    }

    const shape = stairs.shape;
    const resolution = Math.max(1, draft.resolution);
    const inset = Math.max(1, Math.round(resolution * SCENE_STAIRS.transitionInsetIpari));
    const pad = Math.max(inset * 2, Math.round(resolution * SCENE_STAIRS.transitionPadIpari));
    const long = Math.max(shape.w, shape.h);
    const width = Math.min(shape.w, shape.h);
    const center: ScenePoint = [shape.x + shape.w / 2, shape.y + shape.h / 2];
    const radians = (sceneRotation(stairs) * Math.PI) / 180;
    const axis: ScenePoint =
      shape.w >= shape.h ? [Math.cos(radians), Math.sin(radians)] : [-Math.sin(radians), Math.cos(radians)];
    const perpendicular: ScenePoint = [-axis[1], axis[0]];
    const halfLong = long / 2;
    const high: ScenePoint = [center[0] + axis[0] * halfLong, center[1] + axis[1] * halfLong];
    const low: ScenePoint = [center[0] - axis[0] * halfLong, center[1] - axis[1] * halfLong];

    const padNear: ScenePoint = [high[0] - axis[0] * pad, high[1] - axis[1] * pad];
    // Верхняя площадка лежит на полу выше торца марша: ось направлена к верху,
    // поэтому отступаем вдоль неё, а не назад к ступеням.
    const upperFar: ScenePoint = [high[0] + axis[0] * pad, high[1] + axis[1] * pad];
    const padHalfWidth = Math.max(1, (width - inset * 2) / 2);
    const padCorners = this.corners(high, padNear, perpendicular, padHalfWidth);
    const upperCorners = this.corners(upperFar, high, perpendicular, padHalfWidth);
    // Колодец начинается прямо у верхнего торца: над маршем не остаётся
    // проходимой плиты, по которой актор мог бы пройти по воздуху.
    const wellCorners = this.corners(high, low, perpendicular, width / 2);

    const lower = this.localRect(model, stairs.boardId, padCorners, 'lower');
    const upper = this.localRect(model, targetBoardId, upperCorners, 'upper');
    const well = this.localRect(model, targetBoardId, wellCorners, 'well');

    return [lower, upper, well];
  }

  /** Четыре угла прямоугольника по двум точкам оси и половине ширины. */
  private corners(from: ScenePoint, to: ScenePoint, perpendicular: ScenePoint, halfWidth: number): ScenePoint[] {
    const left: ScenePoint = [perpendicular[0] * halfWidth, perpendicular[1] * halfWidth];

    return [
      [from[0] - left[0], from[1] - left[1]],
      [from[0] + left[0], from[1] + left[1]],
      [to[0] - left[0], to[1] - left[1]],
      [to[0] + left[0], to[1] + left[1]],
    ];
  }

  /** Мировые углы → прямоугольник в координатах поля. */
  private localRect(
    model: SceneRenderModel,
    boardId: number,
    corners: ScenePoint[],
    role: TransitionRect['role'],
  ): TransitionRect {
    const transform = this.floors.transform(model, boardId);
    const local = corners.map((point) => this.floors.toLocal(transform, point));
    const xs = local.map((point) => point[0]);
    const ys = local.map((point) => point[1]);
    const x = Math.round(Math.min(...xs));
    const y = Math.round(Math.min(...ys));

    return {
      role,
      boardId,
      x,
      y,
      w: Math.max(1, Math.round(Math.max(...xs) - x)),
      h: Math.max(1, Math.round(Math.max(...ys) - y)),
    };
  }

  /** Свойства технического проёма. */
  private propsOf(role: TransitionRect['role'], stairsId: number): SceneElementProps {
    return {
      kind: 'stairs',
      state: role === 'well' ? 'closed' : 'open',
      sill: 0,
      lintel: 0,
      blocksVision: false,
      generatedByStairs: stairsId,
      stairsTransitionRole: role,
    };
  }
}
