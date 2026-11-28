import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import type { ImageContentBox } from '@/modules/Core/File/Dto/ImageContentBox';
import type { SceneBuilding } from '@/modules/Roleplay/Scene/Dto/SceneBuilding';
import type { SceneConflict } from '@/modules/Roleplay/Scene/Dto/SceneConflict';
import type { SceneDraftElement } from '@/modules/Roleplay/Scene/Dto/SceneDraftElement';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import type { SceneOverlay } from '@/modules/Roleplay/Scene/Dto/SceneOverlay';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneStyle } from '@/modules/Roleplay/Scene/Dto/SceneStyle';
import type { SceneRectHandle } from '@/modules/Roleplay/Scene/Dto/SceneRectHandle';
import type { SceneRoom } from '@/modules/Roleplay/Scene/Dto/SceneRoom';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import type { SceneToolDefinition } from '@/modules/Roleplay/Scene/Dto/SceneToolDefinition';
import type { SceneViewport } from '@/modules/Roleplay/Scene/Dto/SceneViewport';
import type { SceneVertexPart } from '@/modules/Roleplay/Scene/Dto/SceneVertexTarget';
import type { SceneDecorZone } from '@/modules/Roleplay/Scene/Dto/SceneVertexTarget';
import type { SceneHandleSide } from '@/modules/Roleplay/Scene/Enum/SceneHandleSide';
import type { SceneTool } from '@/modules/Roleplay/Scene/Enum/SceneTool';
import type { SceneEditorDocument } from '@/modules/Roleplay/Scene/Interface/SceneEditorDocument';
import { SCENE_ELEMENT_KIND_LABELS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ELEMENT_KIND_LABELS';
import { SCENE_ASSET_COLLECTIONS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ASSET_COLLECTIONS';
import { SCENE_EMPTY_DETAIL } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_EMPTY_DETAIL';
import { SCENE_FLOOR } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FLOOR';
import { SCENE_WALL } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WALL';
import { useSceneDraft } from '@/modules/Roleplay/Scene/Composables/useSceneDraft';
import { useSceneFullscreen } from '@/modules/Roleplay/Scene/Composables/useSceneFullscreen';
import { useScenePreviewActors } from '@/modules/Roleplay/Scene/Composables/useScenePreviewActors';
import { getAssetApi } from '@/modules/Library/Asset/init';
import { SceneApiError } from '@/modules/Roleplay/Scene/Service/SceneApiError';
import { SceneDraftMapper } from '@/modules/Roleplay/Scene/Service/SceneDraftMapper';
import { sceneWallService } from '@/modules/Roleplay/Scene/Service/Instance/sceneWallService';
import { sceneWallGraphService } from '@/modules/Roleplay/Scene/Service/Instance/sceneWallGraphService';
import { sceneGeometryService } from '@/modules/Roleplay/Scene/Service/Instance/sceneGeometryService';
import { sceneRampAttachment, type SceneDeckEnd } from '@/modules/Roleplay/Scene/Service/SceneRampAttachment';
import {
  sceneFootprintLocalPoint,
  sceneSilhouetteLocalPoint,
} from '@/modules/Roleplay/Scene/Service/SceneDecorFootprint';
import {
  sceneObjectMeta,
  sceneObjectTemplateOf,
  sceneObjectTemplateProps,
} from '@/modules/Roleplay/Scene/Service/SceneObjectTemplate';

/** Ручка холста, которой пользуется оболочка редактора. */
interface SceneCanvasHandle {
  fit(): void;
  zoomBy(factor: number): void;
}

/**
 * Контроллер общего редактора сцены: черновик, инструмент, выделение,
 * клавиатура и сохранение. Документ задаёт источник геометрии.
 */
export function useSceneEditor(document: SceneEditorDocument) {
  const mapper = new SceneDraftMapper();
  const state = useSceneDraft(SCENE_EMPTY_DETAIL);
  const canvas = ref<SceneCanvasHandle | null>(null);
  const tool = ref<SceneTool>('select');
  const loading = ref(true);
  const saving = ref(false);
  const error = ref<string | null>(null);
  const notice = ref<string | null>(null);
  /** Обводка основания выбранного декора: клики собираются в полигон. */
  const outlineTarget = ref<SceneDecorZone | null>(null);
  /** Сохранение декора как объекта библиотеки. */
  const objectSaveOpen = ref(false);
  /** Выбор готового объекта из библиотеки. */
  const objectApplyOpen = ref(false);
  /** Готовые объекты палитры и объект, ждущий клика по карте. */
  const objectList = ref<AssetItem[]>([]);
  const objectListLoading = ref(false);
  const objectListError = ref<string | null>(null);
  const pendingObject = ref<AssetItem | null>(null);
  const conflict = ref<SceneConflict | null>(null);
  const archiveOpen = ref(false);
  const archiving = ref(false);
  const viewport = ref<SceneViewport | null>(null);
  const boardPanelKey = ref(0);
  const openPanels = ref<string[]>(['board']);
  const preview = ref(false);
  /** Предпросмотр: показывать нижний этаж сквозь полупрозрачную плиту. */
  const previewCutaway = ref(true);
  const {
    full: previewFull,
    toggle: toggleFullscreen,
    close: closeFullscreen,
  } = useSceneFullscreen({
    target: () => window.document.querySelector<HTMLElement>('.scene-editor'),
    fit: () => canvas.value?.fit(),
  });
  const overlayCosts = ref(false);
  const overlayVisibility = ref(false);
  const overlay = computed<SceneOverlay | null>(() =>
    preview.value && (overlayCosts.value || overlayVisibility.value)
      ? { costs: overlayCosts.value, visibility: overlayVisibility.value, observer: null, radius: null }
      : null,
  );
  const sceneAnimation = ref(readSceneAnimation());
  const waterAnimation = ref(readWaterAnimation());
  const roofsHidden = ref(readRoofsHidden());
  /** Инструмент «Этаж»: вверх или вниз, высота и подпись нового этажа. */
  const floorUp = ref(true);
  const floorHeight = ref(Math.round(Math.max(1, SCENE_EMPTY_DETAIL.resolution) * SCENE_FLOOR.storeyIpari));
  const floorLabel = ref('');
  const maxFloorHeight = computed(() => Math.max(1, draft.value.resolution) * 200);

  /** Направление нового этажа: знак отметки вложения. */
  function setFloorDirection(value: unknown): void {
    floorUp.value = value === 'up';
  }

  const draft = state.draft;
  const selection = state.selection;
  const isDirty = state.isDirty;
  const activeBoard = state.activeBoard;
  const activeEnclosure = computed(() => {
    const board = activeBoard.value;
    if (board === null) {
      return null;
    }

    return draft.value.enclosures.find((item) => item.childBoardId === board.id) ?? null;
  });
  const viewBoards = computed(() => mapper.toViewBoards(draft.value.boards));
  const viewElements = computed(() => mapper.toViewElements(draft.value.elements));
  const viewEnclosures = computed(() => mapper.toViewEnclosures(draft.value.enclosures));
  const activeViewBoard = computed(
    () => viewBoards.value.find((board) => board.id === draft.value.activeBoardId) ?? null,
  );
  const sceneStyle = computed<SceneStyle>(() => ({
    lighting: draft.value.lighting === 'dusk' || draft.value.lighting === 'night' ? draft.value.lighting : 'day',
    weather: draft.value.weather === 'rain' ? 'rain' : 'none',
  }));
  const renderModel = computed<SceneRenderModel>(() => ({
    activeBoardId: draft.value.activeBoardId ?? 0,
    resolution: draft.value.resolution,
    boards: viewBoards.value,
    elements: viewElements.value,
    enclosures: viewEnclosures.value,
    selection: selection.value,
    mode: preview.value ? 'preview' : 'edit',
  }));
  const toolDefinition = computed(() => document.tools.find((item) => item.id === tool.value) ?? document.tools[0]);
  const selectedElement = computed(() =>
    selection.value.length === 1 ? (state.selectedElements.value[0] ?? null) : null,
  );
  const {
    actors: previewActorList,
    selectedId: previewSelectedId,
    selectedActor: previewSelectedActor,
    selectedOnRoof: previewSelectedOnRoof,
    route: previewRoute,
    levelMenu: previewLevelMenu,
    select: selectPreviewActor,
    setSightRadius: setPreviewSightRadius,
    onMapClick: onPreviewClick,
    chooseLevel: previewChooseLevel,
  } = useScenePreviewActors({
    enabled: () => preview.value,
    board: () => activeViewBoard.value,
    elements: () => viewElements.value,
    resolution: () => draft.value.resolution,
    boards: () => viewBoards.value,
    enclosures: () => viewEnclosures.value,
    slabCutaway: () => previewCutaway.value,
  });
  const boardTerrainKind = computed<string | null>(() => {
    const board = activeBoard.value;
    if (board === null) {
      return null;
    }

    const full = draft.value.elements.find(
      (element) =>
        element.boardId === board.id &&
        element.kind === 'terrain' &&
        element.shape.type === 'rect' &&
        element.shape.x === 0 &&
        element.shape.y === 0 &&
        element.shape.w === board.boundWidth &&
        element.shape.h === board.boundHeight,
    );

    return full?.props.kind ?? null;
  });
  const boardIndex = computed(() =>
    activeBoard.value === null ? -1 : draft.value.boards.findIndex((board) => board.id === activeBoard.value?.id),
  );
  const errorVisible = computed({
    get: () => error.value !== null,
    set: (value: boolean) => {
      if (!value) error.value = null;
    },
  });
  const noticeVisible = computed({
    get: () => notice.value !== null,
    set: (value: boolean) => {
      if (!value) notice.value = null;
    },
  });
  const canSave = computed(() => draft.value.id !== null && !loading.value);
  const canUndo = state.canUndo;
  const canRedo = state.canRedo;
  const pathWidth = computed(() =>
    Math.max(1, Math.round(draft.value.resolution * (toolDefinition.value.widthIpari ?? 4))),
  );
  const wallWidth = computed(() =>
    Math.max(
      1,
      Math.round(draft.value.resolution * (toolDefinition.value.wallWidthIpari ?? SCENE_WALL.thicknessIpari)),
    ),
  );
  const rooms = computed<SceneRoom[]>(() => {
    const board = activeBoard.value;
    if (board === null) {
      return [];
    }

    return sceneWallGraphService.rooms(draft.value.elements, board.id, {
      x: 0,
      y: 0,
      width: board.boundWidth,
      height: board.boundHeight,
    });
  });
  const buildings = computed<SceneBuilding[]>(() => {
    const board = activeBoard.value;
    if (board === null) {
      return [];
    }

    return sceneWallGraphService.buildings(draft.value.elements, board.id, {
      x: 0,
      y: 0,
      width: board.boundWidth,
      height: board.boundHeight,
    });
  });
  const selectedRoom = computed<SceneRoom | null>(() => {
    if (selection.value.length < 2) {
      return null;
    }

    const wanted = new Set(selection.value);
    for (const room of rooms.value) {
      if (room.elementIds.length === wanted.size && room.elementIds.every((id) => wanted.has(id))) {
        return room;
      }
    }

    return null;
  });
  const selectedBuilding = computed<SceneBuilding | null>(() => {
    if (selection.value.length < 2) {
      return null;
    }

    const wanted = new Set(selection.value);
    for (const building of buildings.value) {
      if (building.elementIds.length === wanted.size && building.elementIds.every((id) => wanted.has(id))) {
        return building;
      }
    }

    return null;
  });
  const selectedRoomFloor = computed(() => {
    const room = selectedRoom.value;
    if (room === null) {
      return null;
    }

    // Свой пол комнаты — тот, что по площади ближе всего к грани. Пол соседней
    // комнаты или дома внутри двора заметно меньше или больше и не подходит.
    let best: SceneDraftElement | null = null;
    let bestDiff = Infinity;
    for (const elementId of room.floorIds) {
      const element = draft.value.elements.find((item) => item.id === elementId);
      if (element === undefined) {
        continue;
      }

      const diff = Math.abs(shapeArea(element.shape) - room.area);
      if (diff < bestDiff && diff <= room.area * 0.15) {
        best = element;
        bestDiff = diff;
      }
    }

    return best;
  });
  const roomFloorKind = computed({
    get: () => selectedRoomFloor.value?.props.kind ?? 'dirt',
    set: (kind: string) => setRoomFloor(kind),
  });
  const roomAreaText = computed(() => {
    const room = selectedRoom.value;
    if (room === null) {
      return '';
    }

    return `${(room.area / (draft.value.resolution * draft.value.resolution)).toFixed(1)} ипари²`;
  });
  const selectionTitle = computed(() => {
    if (selectedRoom.value !== null) {
      return `Комната · ${roomAreaText.value}`;
    }

    if (selectedBuilding.value !== null) {
      return `Строение · ${selection.value.length} элементов`;
    }

    return 'Элементы';
  });
  const roomOverWater = computed(() => {
    const room = selectedRoom.value;
    if (room === null) {
      return false;
    }

    let x = 0;
    let y = 0;
    for (const point of room.points) {
      x += point[0];
      y += point[1];
    }

    const centroid: ScenePoint = [x / room.points.length, y / room.points.length];

    return draft.value.elements.some(
      (element) =>
        element.kind === 'terrain' &&
        element.props.overWater === true &&
        sceneGeometryService.contains(element.shape, centroid, 0),
    );
  });
  /** Грань, которой соответствует выделенный пол: комната или строение. */
  const floorOwner = computed<{ kind: 'room' | 'building'; elementIds: number[] } | null>(() => {
    const element = selectedElement.value;
    const board = activeBoard.value;
    if (element === null || element.kind !== 'terrain' || board === null) {
      return null;
    }

    const ids = sceneWallGraphService.buildingOfTerrain(draft.value.elements, board.id, element.id, {
      x: 0,
      y: 0,
      width: board.boundWidth,
      height: board.boundHeight,
    });
    if (ids.length <= 1) {
      return null;
    }

    const wanted = new Set(ids);
    const matches = (candidate: { elementIds: number[] }): boolean =>
      candidate.elementIds.length === wanted.size && candidate.elementIds.every((id) => wanted.has(id));

    if (rooms.value.some(matches)) {
      return { kind: 'room', elementIds: ids };
    }

    if (buildings.value.some(matches)) {
      return { kind: 'building', elementIds: ids };
    }

    return null;
  });
  const elementTitle = computed(() =>
    selectedElement.value === null ? 'Элемент' : `Элемент · ${SCENE_ELEMENT_KIND_LABELS[selectedElement.value.kind]}`,
  );

  watch(
    () => selectedElement.value?.id ?? null,
    (elementId) => {
      if (elementId !== null) {
        openPanels.value = ['element'];
      } else if (selection.value.length > 1) {
        openPanels.value = ['multi'];
      } else if (selection.value.length === 0) {
        openPanels.value = ['board'];
      }
    },
  );

  watch(
    () => openPanels.value.includes('objects'),
    (isOpen) => {
      if (isOpen && objectList.value.length === 0 && !objectListLoading.value) {
        void loadObjects();
      }
    },
  );

  onMounted(load);
  onMounted(() => {
    window.addEventListener('beforeunload', onBeforeUnload);
    window.addEventListener('keydown', onKeydown);
  });

  onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onBeforeUnload);
    window.removeEventListener('keydown', onKeydown);
  });

  onBeforeRouteLeave(() => {
    if (!isDirty.value) return true;

    return window.confirm('В локации есть несохранённые изменения. Уйти без сохранения?');
  });

  async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const detail = await document.load();
      state.reset(detail);
      tool.value = 'select';
      floorHeight.value = Math.round(Math.max(1, detail.resolution) * SCENE_FLOOR.storeyIpari);
    } catch (exception) {
      error.value = messageOf(exception);
    } finally {
      loading.value = false;
    }
  }

  async function save(expectedVersion = draft.value.version): Promise<void> {
    const id = draft.value.id;
    if (id === null) return;

    saving.value = true;
    error.value = null;
    notice.value = null;
    try {
      const detail = await document.saveGeometry(id, expectedVersion, state.snapshot());
      state.reset(detail);
      notice.value = 'Локация сохранена';
    } catch (exception) {
      const found = exception instanceof SceneApiError ? conflictOf(exception) : null;
      if (found !== null) {
        conflict.value = found;

        return;
      }

      error.value = messageOf(exception);
    } finally {
      saving.value = false;
    }
  }

  function overwrite(): void {
    const current = conflict.value?.currentVersion ?? null;
    conflict.value = null;
    if (current !== null) {
      void save(current);
    }
  }

  function reload(): void {
    conflict.value = null;
    void load();
  }

  async function archive(): Promise<void> {
    archiving.value = true;
    error.value = null;
    try {
      await document.archive();
      archiveOpen.value = false;
    } catch (exception) {
      error.value = messageOf(exception);
    } finally {
      archiving.value = false;
    }
  }

  function onDraw(from: ScenePoint, to: ScenePoint): void {
    const pending = pendingObject.value;
    if (pending !== null) {
      placeObject(pending, from);

      return;
    }

    const definition = toolDefinition.value;
    if (definition === null) return;
    if (definition.id === 'floor') {
      const elevation = (floorUp.value ? 1 : -1) * Math.abs(floorHeight.value);
      if (state.addFloor(from, to, { elevation, label: floorLabel.value }) !== null) {
        notice.value = 'Этаж создан: план и поля обзора вокруг';
        error.value = null;
        floorLabel.value = '';
      }

      return;
    }

    if (definition.kind === 'opening') {
      insertOpeningOnWall(definition, from, to);

      return;
    }

    if (definition.kind === 'obstacle' && definition.shapeType === 'wall') {
      if (definition.wallMode === 'ring') {
        state.createFromDrag(definition, from, to, presetExtra(definition));
      } else {
        state.createFromDrag(definition, snapWallPoint(from), snapWallPoint(to), presetExtra(definition));
      }

      state.weldWalls();

      return;
    }

    state.createFromDrag(definition, from, to);
  }

  /**
   * Проём ставится на стену, а не в пустое поле.
   *
   * Протяжка вдоль стены задаёт ширину; короткий клик — ширину пресета по
   * центру проекции. Ширина и смещение считаются в целых единицах сцены.
   */
  function insertOpeningOnWall(definition: SceneToolDefinition, from: ScenePoint, to: ScenePoint): void {
    const board = activeBoard.value;
    if (board === null) {
      return;
    }

    const resolution = draft.value.resolution;
    const width = Math.max(1, Math.round(resolution * (definition.openingWidthIpari ?? SCENE_WALL.doorWidthIpari)));
    const minWidth = Math.max(1, Math.round(resolution * SCENE_WALL.minOpeningIpari));
    const tolerance = viewport.value === null ? 0 : 8 / viewport.value.zoom;
    const placement = sceneWallService.place(draft.value.elements, board.id, from, to, width, minWidth, tolerance);
    if (placement === null) {
      error.value = 'Проём ставится на стену: подведите его к полосе стены';

      return;
    }

    const extra = presetExtra(definition) ?? {};
    state.createElement(definition, placement.shape, {
      ...extra,
      wallId: placement.wallId,
      offset: placement.offset,
    });
    error.value = null;
  }

  /** Точка стены притягивается к концу уже нарисованной стены или к сетке. */
  function snapWallPoint(point: ScenePoint): ScenePoint {
    const board = activeBoard.value;
    if (board === null) {
      return point;
    }

    const tolerance = viewport.value === null ? 0 : 12 / viewport.value.zoom;

    return sceneWallService.snapPoint(draft.value.elements, board.id, point, tolerance, board.gridStep);
  }

  /** Готовая фигура из кликов: полигон террейна или обводка основания. */
  function onShape(shape: SceneShape): void {
    if (outlineTarget.value !== null) {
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

      state.createElement(definition, { ...shape, points: clean }, presetExtra(definition));
      state.weldWalls();

      return;
    }

    state.createElement(definition, shape, presetExtra(definition));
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
      extra.shoreWidth = Math.max(1, Math.round(draft.value.resolution * definition.shoreWidthIpari));
    }
    if (definition.depthIpari !== undefined) {
      extra.depth = Math.max(0, Math.round(draft.value.resolution * definition.depthIpari));
    }
    if (definition.heightIpari !== undefined) {
      extra.height = Math.max(1, Math.round(draft.value.resolution * definition.heightIpari));
    }
    if (definition.sillIpari !== undefined) {
      extra.sill = Math.max(0, Math.round(draft.value.resolution * definition.sillIpari));
    }
    if (definition.lintelIpari !== undefined) {
      extra.lintel = Math.max(0, Math.round(draft.value.resolution * definition.lintelIpari));
    }

    return Object.keys(extra).length === 0 ? undefined : extra;
  }

  /** Начинает обводку зоны выбранного декора: основания или силуэта. */
  function startOutline(target: SceneDecorZone): void {
    if (selectedElement.value === null || selectedElement.value.shape.type !== 'point') {
      error.value = 'Обвести зону можно только у точечного декора';

      return;
    }

    outlineTarget.value = target;
    tool.value = 'select';
    error.value = null;
    notice.value =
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
    const element = selectedElement.value;
    const zone = outlineTarget.value;
    outlineTarget.value = null;
    notice.value = null;
    if (element === null || element.shape.type !== 'point' || shape.type !== 'polygon' || zone === null) {
      return;
    }

    if (zone === 'footprint') {
      const offset = element.props.footprint?.offset;
      const points = shape.points.map((point): ScenePoint => sceneFootprintLocalPoint(element, point));
      const footprint = { shape: 'polygon' as const, points, ...(offset === undefined ? {} : { offset }) };
      state.updateElementProps(element.id, { ...element.props, footprint });
      notice.value = 'Основание обведено';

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
    state.updateElementProps(element.id, { ...element.props, silhouette });
    notice.value = 'Зона непрозрачности обведена';
  }

  /** Готовая лента из кликов. */
  function onPath(points: ScenePoint[]): void {
    const definition = toolDefinition.value;
    if (definition === null) return;
    state.createPath(definition, points, pathWidth.value, presetExtra(definition));
  }

  /** Перетаскивание вершины полигона, ленты или зоны декора. */
  function onVertex(elementId: number, index: number, point: ScenePoint, part: SceneVertexPart = 'shape'): void {
    if (part !== 'shape') {
      state.moveZoneVertex(elementId, part, index, point);

      return;
    }

    state.moveVertex(elementId, index, point);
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
      state.moveZoneHandle(elementId, part, index, side, offset, mirror);

      return;
    }

    state.moveHandle(elementId, index, side, offset, mirror);
  }

  /** Перетаскивание ручки ширины ленты. */
  function onWidth(elementId: number, index: number, width: number): void {
    state.setPathWidth(elementId, index, width);
  }

  /** Перетаскивание ручки размера прямоугольника. */
  function onResize(elementId: number, handle: SceneRectHandle, point: ScenePoint): void {
    state.resizeRect(elementId, handle, point);
  }

  /** Поворот прямоугольной опоры ручкой на карте. */
  function onRotate(elementId: number, angle: number): void {
    state.setRotation(elementId, angle);
  }

  /** Двойной клик по контуру вставляет вершину. */
  function onInsertVertex(
    elementId: number,
    point: ScenePoint,
    tolerance: number,
    part: SceneVertexPart = 'shape',
  ): void {
    if (part !== 'shape') {
      state.insertZoneVertex(elementId, part, point, tolerance);

      return;
    }

    state.insertVertex(elementId, point, tolerance);
  }

  /** Alt+клик по вершине удаляет её. */
  function onRemoveVertex(elementId: number, index: number, part: SceneVertexPart = 'shape'): void {
    if (part !== 'shape') {
      state.removeZoneVertex(elementId, part, index);

      return;
    }

    state.removeVertex(elementId, index);
  }

  /** Сглаживает полигон зоны декора. */
  function smoothZone(zone: SceneDecorZone): void {
    if (selectedElement.value === null) return;
    state.smoothZone(selectedElement.value.id, zone);
  }

  /** Убирает кривизну зоны декора. */
  function cornerZone(zone: SceneDecorZone): void {
    if (selectedElement.value === null) return;
    state.cornerZone(selectedElement.value.id, zone);
  }

  /** Шаблон выбранного декора: снимок основания, силуэта и скорости. */
  const objectTemplate = computed(() =>
    selectedElement.value === null ? null : sceneObjectTemplateOf(selectedElement.value, draft.value.resolution),
  );
  const objectMeta = computed(() => (objectTemplate.value === null ? null : sceneObjectMeta(objectTemplate.value)));
  const objectFileId = computed(() => selectedElement.value?.assetPublicId ?? null);
  const objectSuggestedName = computed(() => {
    const label = selectedElement.value?.props.label?.trim() ?? '';

    return label === '' ? 'Объект' : label;
  });

  /** Открывает диалог сохранения объекта. */
  function startSaveObject(): void {
    if (selectedElement.value === null) return;
    if (selectedElement.value.assetPublicId === null) {
      error.value = 'У декора нет ассета: сначала выберите спрайт';

      return;
    }

    error.value = null;
    objectSaveOpen.value = true;
  }

  /** Открывает библиотеку готовых объектов. */
  function startApplyObject(): void {
    if (selectedElement.value === null) return;
    error.value = null;
    objectApplyOpen.value = true;
  }

  function onObjectSaved(item: AssetItem): void {
    notice.value = `Объект «${item.name}» сохранён в библиотеку`;
    void loadObjects();
  }

  /**
   * Готовые объекты коллекции декора.
   *
   * Палитра показывает и общие, и личные записи: объект — это шаблон, а не
   * файл, поэтому делить его по владельцу незачем. Библиотека отдаёт только
   * записи с `meta`, без шаблона ставить нечего.
   */
  async function loadObjects(): Promise<void> {
    objectListLoading.value = true;
    objectListError.value = null;
    try {
      const collection = SCENE_ASSET_COLLECTIONS.decor;
      const [personal, shared] = await Promise.all([
        getAssetApi().findPage({
          collectionModule: collection.module,
          collectionCode: collection.code,
          scope: 'personal',
          hasMeta: true,
          limit: 100,
          offset: 0,
        }),
        getAssetApi().findPage({
          collectionModule: collection.module,
          collectionCode: collection.code,
          scope: 'shared',
          hasMeta: true,
          limit: 100,
          offset: 0,
        }),
      ]);
      objectList.value = [...personal.items, ...shared.items].sort((left, right) =>
        left.name.localeCompare(right.name, 'ru'),
      );
    } catch (caught) {
      objectListError.value =
        caught instanceof SceneApiError ? caught.message : 'Не удалось загрузить объекты библиотеки';
    } finally {
      objectListLoading.value = false;
    }
  }

  /** Вооружает постановку выбранным объектом. */
  function pickObject(item: AssetItem): void {
    if (sceneObjectTemplateProps(item.meta, draft.value.resolution) === null) {
      error.value = `У ассета «${item.name}» нет шаблона объекта`;

      return;
    }

    pendingObject.value = item;
    tool.value = 'decor';
    error.value = null;
    notice.value = `Клик по карте поставит «${item.name}»; Esc — отмена`;
  }

  /** Снимает вооружённую постановку. */
  function cancelObject(): void {
    pendingObject.value = null;
    if (tool.value === 'decor') {
      tool.value = 'select';
    }

    notice.value = null;
  }

  /** Ставит объект в точку карты: спрайт и физика одним шагом истории. */
  function placeObject(item: AssetItem, point: ScenePoint): void {
    const definition = document.tools.find((entry) => entry.id === 'decor');
    const props = sceneObjectTemplateProps(item.meta, draft.value.resolution);
    const board = activeBoard.value;
    if (definition === undefined || props === null || board === null) {
      cancelObject();

      return;
    }

    const shape: SceneShape = {
      type: 'point',
      x: Math.min(board.boundWidth, Math.max(0, Math.round(point[0]))),
      y: Math.min(board.boundHeight, Math.max(0, Math.round(point[1]))),
    };

    state.beginEdit();
    const elementId = state.createElement(definition, shape, props);
    if (elementId !== null && item.filePublicId !== null) {
      state.setElementAsset(elementId, item.filePublicId, item.contentBox ?? null);
    }
    state.endEdit();

    pendingObject.value = null;
    tool.value = 'select';
    notice.value = `Объект «${item.name}» поставлен`;
  }

  /** Применяет шаблон объекта: спрайт и физику одним шагом истории. */
  function onObjectPicked(item: AssetItem): void {
    const element = selectedElement.value;
    if (element === null) return;
    const props = sceneObjectTemplateProps(item.meta, draft.value.resolution);
    if (props === null) {
      error.value = `У ассета «${item.name}» нет шаблона объекта`;

      return;
    }

    state.beginEdit();
    state.updateElementProps(element.id, { ...element.props, ...props });
    if (item.filePublicId !== null) {
      state.setElementAsset(element.id, item.filePublicId, item.contentBox ?? null);
    }
    state.endEdit();
    error.value = null;
    notice.value = `Объект «${item.name}» применён`;
  }

  /** Начало перетаскивания: один шаг истории. */
  function beginEdit(): void {
    state.beginEdit();
  }

  /** Конец перетаскивания. */
  function endEdit(): void {
    state.weldWalls();
    state.endEdit();
  }

  function undo(): void {
    state.undo();
  }

  function redo(): void {
    state.redo();
  }

  /** Одна ширина на все вершины ленты, толщина стены или длина проёма. */
  function setWidthAll(width: number): void {
    if (selectedElement.value === null) return;
    state.setPathWidthAll(selectedElement.value.id, width);
  }

  /** Размер прямоугольника из карточки: мост, настил, террейн. */
  function setRectSize(width: number, height: number): void {
    if (selectedElement.value === null) return;
    state.setRectSize(selectedElement.value.id, width, height);
  }

  /** Кнопка «Всё строение» у выбранной стены. */
  function selectBuilding(): void {
    if (selectedElement.value === null) return;
    onBuilding(selectedElement.value.id);
  }

  /** Вставляет дверь или окно в середину выбранной стены. */
  function insertWallOpening(kind: 'door' | 'window'): void {
    if (selectedElement.value === null) return;
    const elementId = state.insertOpening(selectedElement.value.id, kind);
    if (elementId === null) {
      error.value = 'Дверь и окно ставятся в стену';

      return;
    }

    notice.value = kind === 'window' ? 'Окно вставлено в стену' : 'Дверь вставлена в стену';
    error.value = null;
  }

  /** Сглаживает выделенную фигуру. */
  function smoothShape(): void {
    if (selectedElement.value === null) return;
    state.smoothShape(selectedElement.value.id);
  }

  /** Убирает кривизну выделенной фигуры. */
  function cornerShape(): void {
    if (selectedElement.value === null) return;
    state.cornerShape(selectedElement.value.id);
  }

  /**
   * Приставляет съезд к торцу выбранного моста.
   *
   * Геометрия считается по настилу: высокий конец съезда ложится ровно на торец,
   * длина — 1:3 к подъёму, ширина и скорость наследуются. Так «горбатый» мост
   * собирается из трёх элементов без ручной подгонки координат.
   */
  function attachRamp(end: SceneDeckEnd): void {
    if (selectedElement.value === null) return;
    const attachment = sceneRampAttachment(selectedElement.value, draft.value.elements, draft.value.resolution, end);
    const definition = document.tools.find((item) => item.id === 'ramp');
    if (attachment === null || definition === undefined) {
      error.value = 'К этому торцу съезд не поставить: настил лежит на поверхности';

      return;
    }

    state.createElement(definition, attachment.shape, attachment.props);
    error.value = null;
    notice.value = 'Съезд приставлен к торцу';
  }

  /** Заливка поля террейном выбранного шаблона. */
  function fillTerrain(boardId: number, kind: string): void {
    state.fillTerrain(kind, boardId);
  }

  /** Растягивает выделенный террейн на всё поле. */
  function stretchTerrain(): void {
    if (selectedElement.value === null) return;
    state.stretchTerrain(selectedElement.value.id);
  }

  function onMove(delta: ScenePoint): void {
    state.moveElements(selection.value, delta[0], delta[1]);
  }

  function onSelection(ids: number[]): void {
    outlineTarget.value = null;
    state.select(ids);
  }

  /** Клик областью выбора: комната или строение под точкой. */
  function onPick(scope: 'room' | 'building', point: ScenePoint): void {
    const board = activeBoard.value;
    if (board === null) {
      return;
    }

    let ids: number[];
    if (scope === 'room') {
      let best: SceneRoom | null = null;
      for (const room of rooms.value) {
        if (!sceneGeometryService.pointInPolygon(point, room.points)) {
          continue;
        }

        if (best === null || room.area < best.area) {
          best = room;
        }
      }

      ids = best?.elementIds ?? [];
    } else {
      ids = sceneWallGraphService.buildingAt(draft.value.elements, board.id, point, {
        x: 0,
        y: 0,
        width: board.boundWidth,
        height: board.boundHeight,
      });
    }

    outlineTarget.value = null;
    state.select(ids);
    if (ids.length > 1) {
      openPanels.value = ['multi'];
    } else if (ids.length === 1) {
      openPanels.value = ['element'];
    }
  }

  /** Выбрать грань, которой принадлежит выделенный пол. */
  function selectFloorOwner(): void {
    const owner = floorOwner.value;
    if (owner === null) {
      return;
    }

    outlineTarget.value = null;
    state.select(owner.elementIds);
    openPanels.value = ['multi'];
  }

  /** Строение: связная сеть стен и всё внутри внешнего контура. */
  function onBuilding(wallId: number): void {
    const board = activeBoard.value;
    if (board === null) {
      return;
    }

    const ids = sceneWallGraphService.building(draft.value.elements, board.id, wallId, {
      x: 0,
      y: 0,
      width: board.boundWidth,
      height: board.boundHeight,
    });
    if (ids.length === 0) {
      return;
    }

    outlineTarget.value = null;
    state.select(ids);
    openPanels.value = ids.length > 1 ? ['multi'] : ['element'];
  }

  /** Площадь фигуры в единицах сцены²: для пола достаточно rect/circle/polygon. */
  function shapeArea(shape: SceneShape): number {
    if (shape.type === 'rect') {
      return shape.w * shape.h;
    }

    if (shape.type === 'circle') {
      return Math.PI * shape.r * shape.r;
    }

    if (shape.type !== 'polygon') {
      return 0;
    }

    let area = 0;
    for (let index = 0; index < shape.points.length; index += 1) {
      const current = shape.points[index];
      const next = shape.points[(index + 1) % shape.points.length];
      area += current[0] * next[1] - next[0] * current[1];
    }

    return Math.abs(area) / 2;
  }

  /** Ставит пол комнаты: у существующего меняет тип, иначе создаёт полигон. */
  function setRoomFloor(kind: string): void {
    const room = selectedRoom.value;
    if (room === null) {
      return;
    }

    const floor = selectedRoomFloor.value;
    if (floor !== null) {
      state.updateElementProps(floor.id, { ...floor.props, kind });

      return;
    }

    const definition = document.tools.find((item) => item.id === 'terrain-polygon');
    if (definition === undefined) {
      return;
    }

    const id = state.createElement(
      definition,
      { type: 'polygon', points: room.points },
      { ...(presetExtra(definition) ?? {}), kind, overWater: roomOverWater.value },
    );
    if (id === null) {
      return;
    }

    // Новый пол ложится под уже существующие полы внутри грани, иначе поверх
    // базы. Так пол двора не перекрывает пол дома, стоящего во дворе.
    const existing = draft.value.elements.filter((element) => room.floorIds.includes(element.id));
    if (existing.length > 0) {
      state.setSortOrder(id, Math.max(0, Math.min(...existing.map((element) => element.sortOrder)) - 1));
    }

    state.select([...room.elementIds, id]);
  }

  /** Подгоняет пол комнаты под текущий контур стен. */
  function fitRoomFloor(): void {
    const room = selectedRoom.value;
    if (room === null) {
      return;
    }

    const floor = selectedRoomFloor.value;
    if (floor === null) {
      setRoomFloor(roomFloorKind.value);

      return;
    }

    state.updateElementShape(floor.id, { type: 'polygon', points: room.points });
  }

  function addBoard(): void {
    state.addBoard();
    tool.value = 'select';
  }

  function removeBoard(boardId: number): void {
    if (!state.removeBoard(boardId)) {
      error.value = 'Нельзя удалить последнее поле';
    }
  }

  function renameBoard(boardId: number, name: string): void {
    if (!state.renameBoard(boardId, name)) {
      error.value = 'Имя поля пустое или уже занято';
      boardPanelKey.value += 1;
    }
  }

  function updateBoard(boardId: number, patch: Parameters<typeof state.updateBoard>[1]): void {
    state.updateBoard(boardId, patch);
  }

  function updateEnclosure(boardId: number, patch: Parameters<typeof state.updateEnclosure>[1]): void {
    state.updateEnclosure(boardId, patch);
  }

  function updateBackdrop(boardId: number, publicId: string | null, width: number | null, height: number | null): void {
    state.setBackdrop(boardId, publicId, width, height);
  }

  function updateElementProps(elementProps: SceneElementProps): void {
    if (selectedElement.value === null) return;
    state.updateElementProps(selectedElement.value.id, elementProps);
  }

  function updateElementScale(value: number): void {
    if (selectedElement.value === null) return;
    state.setScale(selectedElement.value.id, value);
  }

  function rescaleResolution(next: number): void {
    if (state.setResolution(next)) {
      notice.value = 'Точность изменена: координаты пересчитаны';
      error.value = null;

      return;
    }

    error.value = 'Точность должна быть степенью двойки от 16 до 1024';
  }

  function updateElementTarget(boardId: number | null): void {
    if (selectedElement.value === null) return;
    state.setElementTarget(selectedElement.value.id, boardId);
  }

  function updateElementAsset(
    publicId: string | null,
    contentBox: ImageContentBox | null,
    preset: SceneElementProps | null,
  ): void {
    const element = selectedElement.value;
    if (element === null) return;

    state.beginEdit();
    if (preset !== null) {
      state.updateElementProps(element.id, { ...element.props, ...preset });
    }
    state.setElementAsset(element.id, publicId, contentBox);
    state.endEdit();
  }

  function removeSelected(): void {
    state.removeSelected();
  }

  function onViewport(next: SceneViewport): void {
    viewport.value = next;
  }

  /** Предпросмотр на весь экран доступен только из предпросмотра. */
  function togglePreviewFull(): void {
    if (!preview.value) return;

    void toggleFullscreen();
  }

  function togglePreview(): void {
    if (preview.value && previewFull.value) {
      void closeFullscreen();
    }
    preview.value = !preview.value;
  }

  function onKeydown(event: KeyboardEvent): void {
    const target = event.target as HTMLElement | null;
    if (target !== null && ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) return;

    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'z') {
      event.preventDefault();
      if (event.shiftKey) {
        state.redo();
      } else {
        state.undo();
      }

      return;
    }

    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'd') {
      event.preventDefault();
      state.duplicateSelected();

      return;
    }

    if ((event.key === 'Delete' || event.key === 'Backspace') && selection.value.length > 0) {
      event.preventDefault();
      state.removeSelected();

      return;
    }

    if (event.key === 'Escape') {
      if (pendingObject.value !== null) {
        cancelObject();

        return;
      }

      if (outlineTarget.value !== null) {
        outlineTarget.value = null;
        notice.value = null;

        return;
      }

      if (previewFull.value) {
        void closeFullscreen();

        return;
      }

      if (preview.value) {
        preview.value = false;

        return;
      }

      tool.value = 'select';
      state.select([]);
    }
  }

  const SCENE_ANIMATION_KEY = 'scene.animation';

  function readSceneAnimation(): boolean {
    if (typeof window === 'undefined') {
      return true;
    }

    const stored = window.localStorage.getItem(SCENE_ANIMATION_KEY);
    if (stored === '0') {
      return false;
    }

    if (stored === '1') {
      return true;
    }

    return !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  function setSceneAnimation(value: boolean | null): void {
    sceneAnimation.value = value === true;
    window.localStorage.setItem(SCENE_ANIMATION_KEY, sceneAnimation.value ? '1' : '0');
  }

  const WATER_ANIMATION_KEY = 'scene.waterAnimation';

  function readWaterAnimation(): boolean {
    if (typeof window === 'undefined') {
      return true;
    }

    const stored = window.localStorage.getItem(WATER_ANIMATION_KEY);
    if (stored === '0') {
      return false;
    }

    if (stored === '1') {
      return true;
    }

    return !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  function setWaterAnimation(value: boolean | null): void {
    waterAnimation.value = value === true;
    window.localStorage.setItem(WATER_ANIMATION_KEY, waterAnimation.value ? '1' : '0');
  }

  const ROOFS_HIDDEN_KEY = 'scene.roofsHidden';

  /**
   * Крыши — настройка обзора: по умолчанию скрыты, чтобы добраться до комнат и
   * пола.
   */
  function readRoofsHidden(): boolean {
    if (typeof window === 'undefined') {
      return true;
    }

    return window.localStorage.getItem(ROOFS_HIDDEN_KEY) !== '0';
  }

  /**
   * Крыши для холста: в редакторе — как в настройке, в предпросмотре — ещё и
   * сами, когда выбранный актор стоит на проходимой крыше.
   */
  const effectiveRoofsHidden = computed(() => roofsHidden.value && !(preview.value && previewSelectedOnRoof.value));

  function setRoofsShown(value: boolean | null): void {
    roofsHidden.value = value !== true;
    window.localStorage.setItem(ROOFS_HIDDEN_KEY, roofsHidden.value ? '1' : '0');
  }

  /** Кнопка-иконка: показать или скрыть крыши. */
  function toggleRoofs(): void {
    setRoofsShown(roofsHidden.value);
  }

  function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (!isDirty.value) return;

    event.preventDefault();
    event.returnValue = '';
  }

  function conflictOf(exception: SceneApiError): SceneConflict | null {
    const details = exception.details;
    if (typeof details !== 'object' || details === null) return null;

    const values = details as Record<string, unknown>;
    if (typeof values.currentVersion !== 'number') return null;

    return {
      currentVersion: values.currentVersion,
      updatedAt: typeof values.updatedAt === 'number' ? values.updatedAt : 0,
      updatedBy: typeof values.updatedBy === 'number' ? values.updatedBy : null,
    };
  }

  function messageOf(exception: unknown): string {
    if (exception instanceof SceneApiError) return exception.message;
    if (exception instanceof Error && exception.message !== '') return exception.message;

    return 'Не удалось выполнить действие';
  }

  return {
    canvas,
    tool,
    loading,
    saving,
    error,
    notice,
    outlineTarget,
    objectSaveOpen,
    objectApplyOpen,
    objectList,
    objectListLoading,
    objectListError,
    pendingObject,
    conflict,
    archiveOpen,
    archiving,
    viewport,
    boardPanelKey,
    openPanels,
    preview,
    previewCutaway,
    previewFull,
    overlayCosts,
    overlayVisibility,
    overlay,
    sceneAnimation,
    waterAnimation,
    roofsHidden,
    floorUp,
    floorHeight,
    floorLabel,
    maxFloorHeight,
    setFloorDirection,
    draft,
    selection,
    isDirty,
    activeBoard,
    activeEnclosure,
    viewBoards,
    viewElements,
    viewEnclosures,
    activeViewBoard,
    sceneStyle,
    renderModel,
    toolDefinition,
    selectedElement,
    previewActorList,
    previewSelectedId,
    previewSelectedActor,
    previewSelectedOnRoof,
    previewRoute,
    previewLevelMenu,
    selectPreviewActor,
    setPreviewSightRadius,
    onPreviewClick,
    previewChooseLevel,
    boardTerrainKind,
    boardIndex,
    errorVisible,
    noticeVisible,
    canSave,
    canUndo,
    canRedo,
    pathWidth,
    wallWidth,
    rooms,
    buildings,
    selectedRoom,
    selectedBuilding,
    selectedRoomFloor,
    roomFloorKind,
    roomAreaText,
    selectionTitle,
    roomOverWater,
    floorOwner,
    elementTitle,
    load,
    save,
    overwrite,
    reload,
    archive,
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
    smoothZone,
    cornerZone,
    objectTemplate,
    objectMeta,
    objectFileId,
    objectSuggestedName,
    startSaveObject,
    startApplyObject,
    onObjectSaved,
    loadObjects,
    pickObject,
    cancelObject,
    placeObject,
    onObjectPicked,
    beginEdit,
    endEdit,
    undo,
    redo,
    setWidthAll,
    setRectSize,
    selectBuilding,
    insertWallOpening,
    smoothShape,
    cornerShape,
    attachRamp,
    fillTerrain,
    stretchTerrain,
    onMove,
    onSelection,
    onPick,
    selectFloorOwner,
    onBuilding,
    setRoomFloor,
    fitRoomFloor,
    addBoard,
    removeBoard,
    renameBoard,
    updateBoard,
    updateEnclosure,
    updateBackdrop,
    updateElementProps,
    updateElementScale,
    rescaleResolution,
    updateElementTarget,
    updateElementAsset,
    removeSelected,
    onViewport,
    togglePreviewFull,
    togglePreview,
    setSceneAnimation,
    setWaterAnimation,
    effectiveRoofsHidden,
    toggleRoofs,
    startOutline,
    state,
  };
}
