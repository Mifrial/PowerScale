import { computed } from 'vue';
import type { ComputedRef, Ref } from 'vue';
import type { SceneDraft } from '@/modules/Roleplay/Scene/Dto/SceneDraft';
import type { SceneDraftBoard } from '@/modules/Roleplay/Scene/Dto/SceneDraftBoard';
import type { SceneDraftElement } from '@/modules/Roleplay/Scene/Dto/SceneDraftElement';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRectHandle } from '@/modules/Roleplay/Scene/Dto/SceneRectHandle';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import type { SceneToolDefinition } from '@/modules/Roleplay/Scene/Dto/SceneToolDefinition';
import type { SceneViewport } from '@/modules/Roleplay/Scene/Dto/SceneViewport';
import type { SceneDecorZone, SceneVertexPart } from '@/modules/Roleplay/Scene/Dto/SceneVertexTarget';
import type { SceneHandleSide } from '@/modules/Roleplay/Scene/Enum/SceneHandleSide';
import type { SceneTool } from '@/modules/Roleplay/Scene/Enum/SceneTool';
import type { SceneEditorDocument } from '@/modules/Roleplay/Scene/Interface/SceneEditorDocument';
import type { useSceneDraft } from '@/modules/Roleplay/Scene/Composables/useSceneDraft';
import { SCENE_WALL } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WALL';
import { sceneWallService } from '@/modules/Roleplay/Scene/Service/Instance/sceneWallService';
import {
  sceneFootprintLocalPoint,
  sceneSilhouetteLocalPoint,
} from '@/modules/Roleplay/Scene/Service/SceneDecorFootprint';

/** Зависимости рисования и жестов холста. */
interface SceneDrawingOptions {
  document: SceneEditorDocument;
  state: ReturnType<typeof useSceneDraft>;
  draft: Ref<SceneDraft>;
  tool: Ref<SceneTool>;
  activeBoard: ComputedRef<SceneDraftBoard | null>;
  selectedElement: ComputedRef<SceneDraftElement | null>;
  viewport: Ref<SceneViewport | null>;
  outlineTarget: Ref<SceneDecorZone | null>;
  error: Ref<string | null>;
  notice: Ref<string | null>;
  floorUp: Ref<boolean>;
  floorHeight: Ref<number>;
  floorLabel: Ref<string>;
}

/**
 * Рисование фигур и жесты холста: создание, вершины, ручки, зоны декора.
 *
 * Объекты из палитры сюда не входят: постановка готового объекта остаётся в
 * контроллере, который решает, рисовать фигуру или ставить объект.
 */
export function useSceneDrawing(options: SceneDrawingOptions) {
  const toolDefinition = computed(
    () => options.document.tools.find((item) => item.id === options.tool.value) ?? options.document.tools[0],
  );
  const pathWidth = computed(() =>
    Math.max(1, Math.round(options.draft.value.resolution * (toolDefinition.value.widthIpari ?? 4))),
  );
  const wallWidth = computed(() =>
    Math.max(
      1,
      Math.round(options.draft.value.resolution * (toolDefinition.value.wallWidthIpari ?? SCENE_WALL.thicknessIpari)),
    ),
  );

  function onDraw(from: ScenePoint, to: ScenePoint): void {
    const definition = toolDefinition.value;
    if (definition === null) return;
    if (definition.id === 'floor') {
      const elevation = (options.floorUp.value ? 1 : -1) * Math.abs(options.floorHeight.value);
      if (options.state.addFloor(from, to, { elevation, label: options.floorLabel.value }) !== null) {
        options.notice.value = 'Этаж создан: план и поля обзора вокруг';
        options.error.value = null;
        options.floorLabel.value = '';
      }

      return;
    }

    if (definition.kind === 'opening') {
      insertOpeningOnWall(definition, from, to);

      return;
    }

    if (definition.kind === 'obstacle' && definition.shapeType === 'wall') {
      if (definition.wallMode === 'ring') {
        options.state.createFromDrag(definition, from, to, presetExtra(definition));
      } else {
        options.state.createFromDrag(definition, snapWallPoint(from), snapWallPoint(to), presetExtra(definition));
      }

      options.state.weldWalls();

      return;
    }

    options.state.createFromDrag(definition, from, to);
  }

  /**
   * Проём ставится на стену, а не в пустое поле.
   *
   * Протяжка вдоль стены задаёт ширину; короткий клик — ширину пресета по
   * центру проекции. Ширина и смещение считаются в целых единицах сцены.
   */
  function insertOpeningOnWall(definition: SceneToolDefinition, from: ScenePoint, to: ScenePoint): void {
    const board = options.activeBoard.value;
    if (board === null) {
      return;
    }

    const resolution = options.draft.value.resolution;
    const width = Math.max(1, Math.round(resolution * (definition.openingWidthIpari ?? SCENE_WALL.doorWidthIpari)));
    const minWidth = Math.max(1, Math.round(resolution * SCENE_WALL.minOpeningIpari));
    const tolerance = options.viewport.value === null ? 0 : 8 / options.viewport.value.zoom;
    const placement = sceneWallService.place(
      options.draft.value.elements,
      board.id,
      from,
      to,
      width,
      minWidth,
      tolerance,
    );
    if (placement === null) {
      options.error.value = 'Проём ставится на стену: подведите его к полосе стены';

      return;
    }

    const extra = presetExtra(definition) ?? {};
    options.state.createElement(definition, placement.shape, {
      ...extra,
      wallId: placement.wallId,
      offset: placement.offset,
    });
    options.error.value = null;
  }

  /** Точка стены притягивается к концу уже нарисованной стены или к сетке. */
  function snapWallPoint(point: ScenePoint): ScenePoint {
    const board = options.activeBoard.value;
    if (board === null) {
      return point;
    }

    const tolerance = options.viewport.value === null ? 0 : 12 / options.viewport.value.zoom;

    return sceneWallService.snapPoint(options.draft.value.elements, board.id, point, tolerance, board.gridStep);
  }

  /** Готовая фигура из кликов: полигон террейна или обводка основания. */
  function onShape(shape: SceneShape): void {
    if (options.outlineTarget.value !== null) {
      applyOutline(shape);

      return;
    }

    const definition = toolDefinition.value;
    if (definition === null) return;
    if (definition.kind === 'obstacle' && definition.shapeType === 'wall' && shape.type === 'wall') {
      const points = shape.points.map((point) => snapWallPoint(point));
      const clean = points.filter(
        (point, index) => index === 0 || point[0] !== points[index - 1][0] || point[1] !== points[index - 1][1],
      );
      if (clean.length < 2) {
        return;
      }

      options.state.createElement(definition, { ...shape, points: clean }, presetExtra(definition));
      options.state.weldWalls();

      return;
    }

    options.state.createElement(definition, shape, presetExtra(definition));
  }

  /**
   * Свойства пресета в единицах сцены: кромка, глубина и высота заданы в ипари.
   *
   * Пресет один на все фигуры, а разрешение локации меняется, поэтому перевод
   * в единицы делается в момент создания, а не в константе.
   */
  function presetExtra(definition: SceneToolDefinition): SceneElementProps | undefined {
    const extra: SceneElementProps = {};
    if (definition.shoreWidthIpari !== undefined) {
      extra.shoreWidth = Math.max(1, Math.round(options.draft.value.resolution * definition.shoreWidthIpari));
    }
    if (definition.depthIpari !== undefined) {
      extra.depth = Math.max(0, Math.round(options.draft.value.resolution * definition.depthIpari));
    }
    if (definition.heightIpari !== undefined) {
      extra.height = Math.max(1, Math.round(options.draft.value.resolution * definition.heightIpari));
    }
    if (definition.sillIpari !== undefined) {
      extra.sill = Math.max(0, Math.round(options.draft.value.resolution * definition.sillIpari));
    }
    if (definition.lintelIpari !== undefined) {
      extra.lintel = Math.max(0, Math.round(options.draft.value.resolution * definition.lintelIpari));
    }

    return Object.keys(extra).length === 0 ? undefined : extra;
  }

  /** Начинает обводку зоны выбранного декора: основания или силуэта. */
  function startOutline(target: SceneDecorZone): void {
    if (options.selectedElement.value === null || options.selectedElement.value.shape.type !== 'point') {
      options.error.value = 'Обвести зону можно только у точечного декора';

      return;
    }

    options.outlineTarget.value = target;
    options.tool.value = 'select';
    options.error.value = null;
    options.notice.value =
      target === 'footprint'
        ? 'Обведите основание: клики по карте, двойной клик — замкнуть, Esc — отмена'
        : 'Обведите зону непрозрачности: клики по карте, двойной клик — замкнуть, Esc — отмена';
  }

  /**
   * Применяет нарисованный полигон как зону декора.
   *
   * Клики приходят в мировых координатах; в свойстве хранится локальный контур
   * от якоря, повёрнутый на `props.rotation`. Поэтому точка переводится обратным
   * поворотом — тогда зона едет вместе со спрайтом.
   */
  function applyOutline(shape: SceneShape): void {
    const element = options.selectedElement.value;
    const zone = options.outlineTarget.value;
    options.outlineTarget.value = null;
    options.notice.value = null;
    if (element === null || element.shape.type !== 'point' || shape.type !== 'polygon' || zone === null) {
      return;
    }

    if (zone === 'footprint') {
      const offset = element.props.footprint?.offset;
      const points = shape.points.map((point): ScenePoint => sceneFootprintLocalPoint(element, point));
      const footprint = { shape: 'polygon' as const, points, ...(offset === undefined ? {} : { offset }) };
      options.state.updateElementProps(element.id, { ...element.props, footprint });
      options.notice.value = 'Основание обведено';

      return;
    }

    const offset = element.props.silhouette?.offset;
    const bottom = element.props.silhouette?.bottom ?? 0;
    const top = element.props.silhouette?.top;
    const points = shape.points.map((point): ScenePoint => sceneSilhouetteLocalPoint(element, point));
    const silhouette = {
      shape: 'polygon' as const,
      points,
      bottom,
      ...(offset === undefined ? {} : { offset }),
      ...(top === undefined ? {} : { top }),
    };
    options.state.updateElementProps(element.id, { ...element.props, silhouette });
    options.notice.value = 'Зона непрозрачности обведена';
  }

  /** Готовая лента из кликов. */
  function onPath(points: ScenePoint[]): void {
    const definition = toolDefinition.value;
    if (definition === null) return;
    options.state.createPath(definition, points, pathWidth.value, presetExtra(definition));
  }

  /** Перетаскивание вершины полигона, ленты или зоны декора. */
  function onVertex(elementId: number, index: number, point: ScenePoint, part: SceneVertexPart = 'shape'): void {
    if (part !== 'shape') {
      options.state.moveZoneVertex(elementId, part, index, point);

      return;
    }

    options.state.moveVertex(elementId, index, point);
  }

  /** Перетаскивание ручки Безье. */
  function onHandle(
    elementId: number,
    index: number,
    side: SceneHandleSide,
    offset: ScenePoint,
    mirror: boolean,
    part: SceneVertexPart = 'shape',
  ): void {
    if (part !== 'shape') {
      options.state.moveZoneHandle(elementId, part, index, side, offset, mirror);

      return;
    }

    options.state.moveHandle(elementId, index, side, offset, mirror);
  }

  /** Перетаскивание ручки ширины ленты. */
  function onWidth(elementId: number, index: number, width: number): void {
    options.state.setPathWidth(elementId, index, width);
  }

  /** Перетаскивание ручки размера прямоугольника. */
  function onResize(elementId: number, handle: SceneRectHandle, point: ScenePoint): void {
    options.state.resizeRect(elementId, handle, point);
  }

  /** Поворот прямоугольной опоры ручкой на карте. */
  function onRotate(elementId: number, angle: number): void {
    options.state.setRotation(elementId, angle);
  }

  /** Двойной клик по контуру вставляет вершину. */
  function onInsertVertex(
    elementId: number,
    point: ScenePoint,
    tolerance: number,
    part: SceneVertexPart = 'shape',
  ): void {
    if (part !== 'shape') {
      options.state.insertZoneVertex(elementId, part, point, tolerance);

      return;
    }

    options.state.insertVertex(elementId, point, tolerance);
  }

  /** Alt+клик по вершине удаляет её. */
  function onRemoveVertex(elementId: number, index: number, part: SceneVertexPart = 'shape'): void {
    if (part !== 'shape') {
      options.state.removeZoneVertex(elementId, part, index);

      return;
    }

    options.state.removeVertex(elementId, index);
  }

  /** Сглаживает полигон зоны декора. */
  function smoothZone(zone: SceneDecorZone): void {
    if (options.selectedElement.value === null) return;
    options.state.smoothZone(options.selectedElement.value.id, zone);
  }

  /** Убирает кривизну зоны декора. */
  function cornerZone(zone: SceneDecorZone): void {
    if (options.selectedElement.value === null) return;
    options.state.cornerZone(options.selectedElement.value.id, zone);
  }

  return {
    toolDefinition,
    pathWidth,
    wallWidth,
    onDraw,
    onShape,
    onPath,
    onVertex,
    onHandle,
    onWidth,
    onResize,
    onRotate,
    onInsertVertex,
    onRemoveVertex,
    startOutline,
    smoothZone,
    cornerZone,
    presetExtra,
  };
}
