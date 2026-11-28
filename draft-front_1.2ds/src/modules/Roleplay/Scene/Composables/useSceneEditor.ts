import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import type { ImageContentBox } from '@/modules/Core/File/Dto/ImageContentBox';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import type { SceneOverlay } from '@/modules/Roleplay/Scene/Dto/SceneOverlay';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneRenderModel } from '@/modules/Roleplay/Scene/Dto/SceneRenderModel';
import type { SceneStyle } from '@/modules/Roleplay/Scene/Dto/SceneStyle';
import type { SceneViewport } from '@/modules/Roleplay/Scene/Dto/SceneViewport';
import type { SceneDecorZone } from '@/modules/Roleplay/Scene/Dto/SceneVertexTarget';
import type { SceneTool } from '@/modules/Roleplay/Scene/Enum/SceneTool';
import type { SceneEditorDocument } from '@/modules/Roleplay/Scene/Interface/SceneEditorDocument';
import { SCENE_ELEMENT_KIND_LABELS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_ELEMENT_KIND_LABELS';
import { SCENE_EMPTY_DETAIL } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_EMPTY_DETAIL';
import { SCENE_FLOOR } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FLOOR';
import { useSceneDraft } from '@/modules/Roleplay/Scene/Composables/useSceneDraft';
import { useSceneDocumentSession } from '@/modules/Roleplay/Scene/Composables/useSceneDocumentSession';
import { useSceneDrawing } from '@/modules/Roleplay/Scene/Composables/useSceneDrawing';
import { useSceneFullscreen } from '@/modules/Roleplay/Scene/Composables/useSceneFullscreen';
import { useSceneObjectPalette } from '@/modules/Roleplay/Scene/Composables/useSceneObjectPalette';
import { useScenePreviewActors } from '@/modules/Roleplay/Scene/Composables/useScenePreviewActors';
import { useSceneRoomFloor } from '@/modules/Roleplay/Scene/Composables/useSceneRoomFloor';
import { useSceneViewPreferences } from '@/modules/Roleplay/Scene/Composables/useSceneViewPreferences';
import { SceneDraftMapper } from '@/modules/Roleplay/Scene/Service/SceneDraftMapper';
import { sceneRampAttachment, type SceneDeckEnd } from '@/modules/Roleplay/Scene/Service/SceneRampAttachment';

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
  /** Обводка основания выбранного декора: клики собираются в полигон. */
  const outlineTarget = ref<SceneDecorZone | null>(null);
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
  const {
    loading,
    saving,
    error,
    notice,
    conflict,
    archiveOpen,
    archiving,
    errorVisible,
    noticeVisible,
    canSave,
    load,
    save,
    overwrite,
    reload,
    archive,
  } = useSceneDocumentSession({ document, state, draft, tool, floorHeight });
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
  const selectedElement = computed(() =>
    selection.value.length === 1 ? (state.selectedElements.value[0] ?? null) : null,
  );
  const {
    objectSaveOpen,
    objectApplyOpen,
    objectList,
    objectListLoading,
    objectListError,
    pendingObject,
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
  } = useSceneObjectPalette({ document, state, draft, activeBoard, selectedElement, tool, error, notice });

  const {
    toolDefinition,
    pathWidth,
    wallWidth,
    onDraw: draw,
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
  } = useSceneDrawing({
    document,
    state,
    draft,
    tool,
    activeBoard,
    selectedElement,
    viewport,
    outlineTarget,
    error,
    notice,
    floorUp,
    floorHeight,
    floorLabel,
  });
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

  const {
    sceneAnimation,
    waterAnimation,
    roofsHidden,
    effectiveRoofsHidden,
    setSceneAnimation,
    setWaterAnimation,
    toggleRoofs,
  } = useSceneViewPreferences({ preview, selectedOnRoof: previewSelectedOnRoof });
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
  const canUndo = state.canUndo;
  const canRedo = state.canRedo;
  const {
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
    selectBuilding,
    onPick,
    selectFloorOwner,
    onBuilding,
    setRoomFloor,
    fitRoomFloor,
  } = useSceneRoomFloor({
    document,
    state,
    draft,
    selection,
    selectedElement,
    activeBoard,
    outlineTarget,
    openPanels,
    createPreset: (definition) => presetExtra(definition),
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

  /** Рисование начинает объект из палитры, иначе — обычный инструмент. */
  function onDraw(from: ScenePoint, to: ScenePoint): void {
    const pending = pendingObject.value;
    if (pending !== null) {
      placeObject(pending, from);

      return;
    }

    draw(from, to);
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

  function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (!isDirty.value) return;

    event.preventDefault();
    event.returnValue = '';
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
