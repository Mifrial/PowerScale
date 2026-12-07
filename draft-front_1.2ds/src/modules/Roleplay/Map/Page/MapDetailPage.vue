<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import NoticeSnackbar from '@/modules/Core/UI/Component/NoticeSnackbar.vue';
import type { MapAreaEdit } from '@/modules/Roleplay/Map/Dto/MapAreaEdit';
import type { MapCityDefaults } from '@/modules/Roleplay/Map/Dto/MapCityDefaults';
import type { MapCityOptions } from '@/modules/Roleplay/Map/Dto/MapCityOptions';
import type { MapHit } from '@/modules/Roleplay/Map/Dto/MapHit';
import type { MapLineEdit } from '@/modules/Roleplay/Map/Dto/MapLineEdit';
import type { MapLineDecor } from '@/modules/Roleplay/Map/Dto/MapLineDecor';
import type { MapGroupEdit } from '@/modules/Roleplay/Map/Dto/MapGroupEdit';
import type { MapMeta } from '@/modules/Roleplay/Map/Dto/MapMeta';
import type { MapLinkBack } from '@/modules/Roleplay/Map/Dto/MapLinkBack';
import type { MapNodeEdit } from '@/modules/Roleplay/Map/Dto/MapNodeEdit';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSettlementEdit } from '@/modules/Roleplay/Map/Dto/MapSettlementEdit';
import type { MapSize } from '@/modules/Roleplay/Map/Dto/MapSize';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import type { MapSymbolContourZone, MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapVariantEdit } from '@/modules/Roleplay/Map/Dto/MapVariantEdit';
import type { MapSpriteAsset } from '@/modules/Roleplay/Map/Dto/MapSpriteAsset';
import type { MapDetailMode } from '@/modules/Roleplay/Map/Enum/MapDetailMode';
import { useMapDetail } from '@/modules/Roleplay/Map/Composables/useMapDetail';
import { useMapDraft } from '@/modules/Roleplay/Map/Composables/useMapDraft';
import { useMapEditor } from '@/modules/Roleplay/Map/Composables/useMapEditor';
import { useMapRecognition } from '@/modules/Roleplay/Map/Composables/useMapRecognition';
import { useMapRoute } from '@/modules/Roleplay/Map/Composables/useMapRoute';
import { useMapSymbols } from '@/modules/Roleplay/Map/Composables/useMapSymbols';
import { mapCityStampService, mapGeometryService, mapSettlementService } from '@/modules/Roleplay/Map/init';
import { symbolDefaults } from '@/modules/Roleplay/Map/Service/MapSymbolTemplate';
import MapCanvas from '@/modules/Roleplay/Map/Component/Map/MapCanvas.vue';
import MapToolbar from '@/modules/Roleplay/Map/Component/Map/MapToolbar.vue';
import MapSidebar from '@/modules/Roleplay/Map/Component/Map/MapSidebar.vue';
import MapSymbolPanel from '@/modules/Roleplay/Map/Component/Map/MapSymbolPanel.vue';
import MapSymbolInspector from '@/modules/Roleplay/Map/Component/Map/MapSymbolInspector.vue';
import MapSettlementInspector from '@/modules/Roleplay/Map/Component/Map/MapSettlementInspector.vue';
import MapSettlementDialog from '@/modules/Roleplay/Map/Component/Map/MapSettlementDialog.vue';
import MapRecognitionPanel from '@/modules/Roleplay/Map/Component/Map/MapRecognitionPanel.vue';
import MapRoutePanel from '@/modules/Roleplay/Map/Component/Map/MapRoutePanel.vue';
import MapInfoPanel from '@/modules/Roleplay/Map/Component/Map/MapInfoPanel.vue';
import MapNodeDialog from '@/modules/Roleplay/Map/Component/Map/MapNodeDialog.vue';
import MapAreaDialog from '@/modules/Roleplay/Map/Component/Map/MapAreaDialog.vue';
import MapGroupDialog from '@/modules/Roleplay/Map/Component/Map/MapGroupDialog.vue';
import MapLineDialog from '@/modules/Roleplay/Map/Component/Map/MapLineDialog.vue';
import MapVariantDialog from '@/modules/Roleplay/Map/Component/Map/MapVariantDialog.vue';
import MapCalibrationDialog from '@/modules/Roleplay/Map/Component/Map/MapCalibrationDialog.vue';
import MapCityDialog from '@/modules/Roleplay/Map/Component/Map/MapCityDialog.vue';
import MapSettingsDialog from '@/modules/Roleplay/Map/Component/Map/MapSettingsDialog.vue';
import { MAP_CANVAS_CONFIG } from '@/modules/Roleplay/Map/Constant/Canvas/MAP_CANVAS_CONFIG';
import { MAP_DECOR_SETS } from '@/modules/Roleplay/Map/Constant/Map/MAP_DECOR';
import { MAP_FILL_OPACITY } from '@/modules/Roleplay/Map/Constant/Map/MAP_FILL_OPACITY';
import { MAP_SCATTER_OPTIONS, MAP_SCATTER_PRESETS } from '@/modules/Roleplay/Map/Constant/Map/MAP_SCATTER';
import { useMapBreadcrumbsStore } from '@/modules/Roleplay/Map/Store/mapBreadcrumbs';
import MapConflictDialog from '@/modules/Roleplay/Map/Component/Map/MapConflictDialog.vue';
import MapHelpDialog from '@/modules/Roleplay/Map/Component/Map/MapHelpDialog.vue';

const route = useRoute();
const router = useRouter();
const breadcrumbs = useMapBreadcrumbsStore();
const draftState = useMapDraft();
const detail = useMapDetail({ map: draftState.draft });
const { draft, saving, conflict, dirty, canEdit, error: saveError } = draftState;
const { catalog, variant, selectedVariantId, selected, loading, error: loadError } = detail;
const routeState = useMapRoute({ map: draft, variant });

const mode = ref<MapDetailMode>('view');
/** Правки доступны только на вкладке редактора: просмотр не двигает объекты. */
const editing = computed(() => mode.value === 'edit' && canEdit.value);
const nodeOpen = ref(false);
const nodeTargetId = ref<number | null>(null);
const pendingPoint = ref<MapPoint | null>(null);
const areaOpen = ref(false);
const areaTargetId = ref<number | null>(null);
const pendingPath = ref<MapPoint[] | null>(null);
const lineOpen = ref(false);
const lineTargetId = ref<number | null>(null);
const pendingLine = ref<MapPoint[] | null>(null);
const variantOpen = ref(false);
const variantTargetId = ref<number | null>(null);
const suggestedScale = ref<number | null>(null);
const calibrationOpen = ref(false);
const calibrationPixels = ref(0);
const settingsOpen = ref(false);
const conflictOpen = ref(false);
const helpOpen = ref(false);
const cityOpen = ref(false);
const cityPoint = ref<MapPoint | null>(null);
const cityNodeId = ref<number | null>(null);
/** Пятно, которое переставляем: null — новое место. */
const cityAreaId = ref<number | null>(null);
const cityName = ref('');
const cityIcon = ref('mdi-city');
const cityDefaults = ref<MapCityDefaults>(mapCityStampService.defaults('mdi-city'));
const settlementOpen = ref(false);
const settlementPoint = ref<MapPoint | null>(null);
const settlementAssetId = ref<number | null>(null);
/** Показывать подписи всех областей; по умолчанию только крупные. */
const showAreaLabels = ref(false);
const notice = ref<string | null>(null);
/** Родительская карта, с которой пришли по ссылке; null — перехода не было. */
const backMap = ref<MapLinkBack | null>(null);
const pendingLineDefaults = ref<{
  color: string;
  speed: number;
  width: number;
  colorBlend?: number;
  decor?: MapLineDecor;
} | null>(null);

const editor = useMapEditor({
  map: draft,
  variant,
  selected,
  draft: draftState,
  editing,
  onOpenNode: (nodeId) => openNode(nodeId),
  onCreateNode: (point) => {
    nodeTargetId.value = null;
    pendingPoint.value = point;
    nodeOpen.value = true;
  },
  onCreateCity: (point) => {
    if (draft.value?.kind === 'region') {
      void openSettlementCreate(point);
    } else {
      openCityStamp(point);
    }
  },
  onCreateArea: (path) => {
    areaTargetId.value = null;
    pendingPath.value = path;
    areaOpen.value = true;
  },
  onCreateRect: (path) => {
    areaTargetId.value = null;
    pendingPath.value = path;
    areaOpen.value = true;
  },
  onCreateLine: (points) => {
    lineTargetId.value = null;
    pendingLine.value = points;
    lineOpen.value = true;
  },
  onCalibrate: (points) => {
    calibrationPixels.value = mapGeometryService.distance(points[0], points[1]);
    calibrationOpen.value = true;
  },
});

const symbolState = useMapSymbols({
  map: draft,
  draft: draftState,
  variantId: computed(() => variant.value?.id ?? null),
});
/** Указатель занят кистью штампов: движения не уходят в панораму. */
const symbolPointer = ref(false);
/** Перетаскиваемая вершина контура штампа; null — не тянем. */
const footprintDrag = ref<number | null>(null);
/** Активная вершина: для неё видны направляющие-заглушки ручек. */
const footprintActive = ref<number | null>(null);
/** Перетаскиваемая ручка Безье; null — не тянем. */
const footprintHandleDrag = ref<{ index: number; side: 'in' | 'out' } | null>(null);

// Завершение правки любым способом отпускает вершину: Enter может прийти
// посреди перетаскивания.
watch(
  () => symbolState.footprintEditing.value,
  (editing) => {
    if (!editing) {
      footprintDrag.value = null;
      footprintHandleDrag.value = null;
      footprintActive.value = null;
    }
  },
);

/** Запоминает контур по силуэту спрайта. */
async function onFitFootprint(zone: MapSymbolContourZone): Promise<void> {
  const fitted = await symbolState.fitFootprint(zone);
  if (fitted) notice.value = 'Контур подобран по силуэту спрайта';
}

/** Области текущего варианта: по ним идёт рассыпка штампов. */
const scatterAreas = computed(() => {
  const currentVariantId = variant.value?.id;
  if (currentVariantId === undefined) return [];

  return (draft.value?.areas ?? [])
    .map((area) => {
      const shape = area.shapes.find((candidate) => candidate.variantId === currentVariantId && candidate.isPresent);
      if (!shape || shape.path.length < 3) return null;

      const set = area.decor?.set;
      const title =
        area.label ||
        (set !== undefined ? MAP_DECOR_SETS[set]?.title : undefined) ||
        (area.layer === 'surface' ? 'Поверхность' : 'Объект');

      return {
        value: area.id,
        title,
        size: Math.abs(mapGeometryService.polygonArea(shape.path)),
      };
    })
    .filter((area): area is { value: number; title: string; size: number } => area !== null)
    .sort((left, right) => right.size - left.size || left.title.localeCompare(right.title, 'ru'))
    .map((area) => ({ value: area.value, title: `${area.title} — ${Math.round(area.size / 1000)} тыс. px²` }));
});

/** Пресеты, для которых в библиотеке есть хотя бы один спрайт. */
const scatterOptions = computed(() => {
  const codes = new Set(
    symbolState.items.value.map((item) => String(item.meta?.code ?? '')).filter((code) => code !== ''),
  );

  return MAP_SCATTER_OPTIONS.filter((option) =>
    MAP_SCATTER_PRESETS[option.value].layers.some((layer) => codes.has(layer.code)),
  );
});

/** Спрайты, которыми можно засеивать области: деревья, камни, горы. */
const spriteAssets = computed<MapSpriteAsset[]>(() =>
  symbolState.items.value.flatMap((item) => {
    const publicId = item.filePublicId;
    const code = String(item.meta?.code ?? '');
    const kind = String(item.meta?.kind ?? '');
    if (publicId === null || code === '' || (kind !== 'tree' && kind !== 'rock' && kind !== 'mountain')) return [];

    return [{ code, name: item.name, publicId, meta: item.meta ?? {} }];
  }),
);

/** Выбранный штамп поселения и его узел: в UI это один объект. */
const settlementSymbol = computed(() => symbolState.selected.value);
const settlementNode = computed(() => {
  const nodeId = settlementSymbol.value?.nodeId;
  if (nodeId === null || nodeId === undefined) return null;

  return draft.value?.nodes.find((node) => node.id === nodeId) ?? null;
});
const settlementAssets = computed(() => mapSettlementService.settlementAssets(symbolState.items.value));

/** Панель штампа открыта, пока он выбран; закрытие снимает выбор. */
const symbolInspectorOpen = computed({
  get: () => symbolState.selected.value !== null && !(settlementSymbol.value && settlementNode.value),
  set: (open) => {
    if (!open) symbolState.select(null);
  },
});

/** Панель поселения: место и спрайт правятся одним слайдером. */
const settlementInspectorOpen = computed({
  get: () => settlementSymbol.value !== null && settlementNode.value !== null,
  set: (open) => {
    if (!open) symbolState.select(null);
  },
});
/** Место, открытое кликом в просмотре: только узел, без технических объектов. */
const viewPlace = computed(() => (mode.value === 'view' && selected.value?.kind === 'node' ? selected.value : null));

async function onScatter(request: {
  areaId: number;
  preset: string;
  density: number;
  scale: number;
  seed: number;
  layers?: { code: string; share: number }[];
}): Promise<void> {
  const area = draft.value?.areas.find((candidate) => candidate.id === request.areaId);
  if (!area) return;
  const count = await symbolState.scatterArea(area, request);
  if (count > 0) notice.value = `Рассыпано штампов: ${count}`;
}

/** Запоминает контур выбранного штампа в шаблон его ассета. */
async function onSaveSymbolTemplate(zone: MapSymbolContourZone): Promise<void> {
  const saved = await symbolState.saveContourToAsset(zone);
  if (saved) {
    const titles: Record<MapSymbolContourZone, string> = {
      base: 'Основание',
      front: 'Передний план',
      trampled: 'Земля',
      shadow: 'Тень',
    };
    notice.value = `${titles[zone]} сохранён в шаблон`;
  }
}

/** Запоминает вид поселения — контуры, землю и тень — в шаблон ассета. */
async function onSaveSettlementTemplate(): Promise<void> {
  const saved = await symbolState.saveSymbolTemplate();
  if (saved) notice.value = 'Вид поселения сохранён в шаблон ассета';
}

const recognition = useMapRecognition({
  variant,
  viewport: editor.viewport,
  canvasSize: editor.canvasSize,
  worldSize: editor.worldSize,
  draft: draftState,
});
const { previewMask, previewPaths, previewExcluded } = recognition;
const recognitionPress = ref<MapPoint | null>(null);

watch(
  () => [editor.tool.value, mode.value],
  () => {
    if (editor.tool.value !== 'recognize' || mode.value !== 'edit') recognition.clearPreview();
  },
);

const nodeTarget = computed(() => draft.value?.nodes.find((node) => node.id === nodeTargetId.value) ?? null);
const nodeTargetHasArea = computed(() => {
  const target = nodeTarget.value;
  if (!target) return false;

  return (draft.value?.areas ?? []).some((area) => area.nodeId === target.id);
});
const areaTarget = computed(() => draft.value?.areas.find((area) => area.id === areaTargetId.value) ?? null);

const groupOpen = ref(false);
const groupTargetId = ref<number | null>(null);
const groupTarget = computed(() => draft.value?.groups.find((group) => group.id === groupTargetId.value) ?? null);
const groupMembers = computed(() => {
  const variantId = variant.value?.id;
  const groupId = groupTargetId.value;
  if (variantId === undefined || groupId === null) return [];

  return (draft.value?.areas ?? []).filter(
    (area) => area.groupId === groupId && area.shapes.some((shape) => shape.variantId === variantId && shape.isPresent),
  );
});
const lineTarget = computed(() => draft.value?.lines.find((line) => line.id === lineTargetId.value) ?? null);
const variantTarget = computed(
  () => draft.value?.variants.find((candidate) => candidate.id === variantTargetId.value) ?? null,
);

const areaTargetNode = computed(() => {
  const nodeId = areaTarget.value?.nodeId;
  if (nodeId === null || nodeId === undefined) return null;

  return draft.value?.nodes.find((node) => node.id === nodeId) ?? null;
});

const mapOptions = computed<MapSummary[]>(() => catalog.value.filter((candidate) => candidate.id !== draft.value?.id));

const draftSize = computed(() => Math.max(editor.draftArea.value.length, editor.draftLine.value.length));
const lineDefaults = computed(() => pendingLineDefaults.value);
const activeLineIndex = computed(() => {
  const target = editor.activeTarget.value;
  if (
    target === null ||
    (target.kind !== 'line-vertex' &&
      target.kind !== 'line-width' &&
      target.kind !== 'line-handle-in' &&
      target.kind !== 'line-handle-out')
  ) {
    return null;
  }

  return target.index;
});
const rulerLabel = computed(() => {
  const points = editor.rulerPoints.value;
  if (points.length < 2) return null;
  const millimetersPerPixel = variant.value?.millimetersPerPixel ?? null;
  if (millimetersPerPixel === null) {
    return `${Math.round(editor.rulerPixels.value)} px · масштаб не задан`;
  }
  const meters = (editor.rulerPixels.value * millimetersPerPixel) / 1000;
  const text = meters >= 1000 ? `${(meters / 1000).toFixed(2)} км` : `${Math.round(meters)} м`;

  return `${text} · ${Math.round(editor.rulerPixels.value)} px`;
});

/** Ближайшая вершина черновика в пределах экранного допуска. */
function footprintVertexAt(point: MapPoint): number | null {
  const tolerance = MAP_CANVAS_CONFIG.vertexHitRadius / (editor.viewport.value.scale || 1);
  let nearest: number | null = null;
  let distance = tolerance;
  // Черновик на холсте — развёрнутая кривая, а тянуть надо вершины: индекс
  // точки кривой не совпадает с индексом вершины.
  const points = symbolState.footprintAnchors.value;
  for (let index = 0; index < points.length; index += 1) {
    const current = mapGeometryService.distance(point, points[index]);
    if (current <= distance) {
      nearest = index;
      distance = current;
    }
  }

  return nearest;
}

/** Ближайшее ребро черновика: вставка идёт после его начальной вершины. */
function footprintEdgeAt(point: MapPoint, tolerance?: number): number | null {
  const anchors = symbolState.footprintAnchors.value;
  const preview = symbolState.footprintPreview.value;
  if (anchors.length < 3 || preview.length < 3) return null;
  const reach = tolerance ?? MAP_CANVAS_CONFIG.vertexHitRadius / (editor.viewport.value.scale || 1);
  // Кривая развёрнута по сегментам: клик по её середине должен попадать в
  // ребро между теми же вершинами, а не в далёкую хорду.
  const samples = preview.length === anchors.length ? 1 : Math.max(1, Math.round(preview.length / anchors.length));
  let nearest: number | null = null;
  let distance = reach;
  for (let index = 0; index < preview.length; index += 1) {
    const next = (index + 1) % preview.length;
    const current = mapGeometryService.distanceToSegment(point, preview[index], preview[next]);
    if (current <= distance) {
      distance = current;
      nearest = Math.min(anchors.length - 1, Math.floor(index / samples));
    }
  }

  return nearest;
}

/** Экранная длина направляющей-заглушки в мировых единицах. */
function footprintStub(): number {
  return MAP_CANVAS_CONFIG.handleStub / (editor.viewport.value.scale || 1);
}

/** Точка ручки в мире: сохранённая или заглушка у активной вершины. */
function footprintHandlePoint(index: number, side: 'in' | 'out'): MapPoint | null {
  const handles = symbolState.footprintHandlesWorld.value;
  const handle = handles[index];
  if (!handle) return null;
  const stored = handle[side];
  const length = Math.hypot(stored[0] - handle.point[0], stored[1] - handle.point[1]);
  if (length > 1) return stored;
  if (footprintActive.value !== index) return null;
  const anchors = symbolState.footprintAnchors.value;
  if (anchors.length < 3) return null;
  const previous = anchors[(index - 1 + anchors.length) % anchors.length];
  const next = anchors[(index + 1) % anchors.length];
  const dx = next[0] - previous[0];
  const dy = next[1] - previous[1];
  const direction = Math.hypot(dx, dy);
  if (direction < 1e-6) return null;
  const sign = side === 'in' ? -1 : 1;

  return [
    handle.point[0] + (dx / direction) * footprintStub() * sign,
    handle.point[1] + (dy / direction) * footprintStub() * sign,
  ];
}

/** Ближайшая ручка черновика в пределах допуска. */
function footprintHandleAt(point: MapPoint): { index: number; side: 'in' | 'out' } | null {
  const tolerance = MAP_CANVAS_CONFIG.vertexHitRadius / (editor.viewport.value.scale || 1);
  const handles = symbolState.footprintHandlesWorld.value;
  let nearest: { index: number; side: 'in' | 'out' } | null = null;
  let distance = tolerance;
  for (let index = 0; index < handles.length; index += 1) {
    for (const side of ['in', 'out'] as const) {
      const handle = footprintHandlePoint(index, side);
      if (handle === null) continue;
      const current = mapGeometryService.distance(point, handle);
      if (current <= distance) {
        nearest = { index, side };
        distance = current;
      }
    }
  }

  return nearest;
}

/** Удаляет активную вершину: клавиша Delete или кнопка в панели. */
function removeActiveFootprintPoint(): void {
  const count = symbolState.footprintAnchors.value.length;
  if (count <= 3) return;
  const index = footprintActive.value ?? count - 1;
  symbolState.removeFootprintPoint(index);
  const left = symbolState.footprintAnchors.value.length;
  footprintActive.value = left > 0 ? Math.min(index, left - 1) : null;
}

function onCanvasPointerDown(
  point: MapPoint,
  screen: { x: number; y: number },
  button: number,
  alt: boolean,
  shift: boolean,
): void {
  if (mode.value === 'route') {
    if (button === 0) routeState.pick(point);

    return;
  }
  // Контур рисуется кликами по карте, а не рамкой/панорамой: вершину тянем,
  // по ребру вставляем новую, по пустому месту добавляем точку.
  if (mode.value === 'edit' && button === 0 && symbolState.footprintEditing.value) {
    const handle = footprintHandleAt(point);
    if (handle !== null) {
      footprintActive.value = handle.index;
      footprintHandleDrag.value = handle;

      return;
    }
    const vertex = footprintVertexAt(point);
    if (vertex !== null) {
      footprintActive.value = vertex;
      footprintDrag.value = vertex;

      return;
    }
    const edge = footprintEdgeAt(point);
    if (edge !== null) {
      symbolState.insertFootprintPoint(edge, point);
      footprintActive.value = edge + 1;
      footprintDrag.value = edge + 1;

      return;
    }
    if (symbolState.footprintAnchors.value.length >= 3) {
      // Клик мимо готового контура не рвёт его концом: вершина встаёт в
      // ближайшее ребро, как при дорисовке области.
      const nearest = footprintEdgeAt(point, Number.POSITIVE_INFINITY);
      if (nearest !== null) {
        symbolState.insertFootprintPoint(nearest, point);
        footprintActive.value = nearest + 1;
        footprintDrag.value = nearest + 1;

        return;
      }
    }
    // Первые три вершины ставятся подряд: клик по пустому месту достраивает
    // многоугольник.
    symbolState.addFootprintPoint(point);
    footprintActive.value = Math.max(0, symbolState.footprintAnchors.value.length - 1);

    return;
  }
  if (mode.value === 'edit' && editor.tool.value === 'symbol') {
    if (button === 0) {
      const armed = symbolState.asset.value;
      if (armed !== null && mapSettlementService.isSettlementAsset(armed.meta as MapSymbolMeta | null | undefined)) {
        selected.value = null;
        editor.clearTarget();
        editor.clearSelection();
        void openSettlementCreate(point, armed.id);

        return;
      }
      symbolPointer.value = true;
      selected.value = null;
      editor.clearTarget();
      editor.clearSelection();
      symbolState.onPointerDown(point, alt);

      return;
    }
    // Правая и средняя кнопки остаются панорамой.
    editor.onPointerDown(point, screen, button, alt, shift);

    return;
  }
  if (mode.value === 'edit' && editor.tool.value === 'recognize') {
    recognitionPress.value = point;
  }
  // Обычный инструмент тоже выбирает и переносит штампы: клик по городу
  // должен давать город, а не пятно под ним.
  if (mode.value === 'edit' && editor.tool.value === 'view' && button === 0) {
    const symbol = symbolState.hitTest(point);
    if (symbol !== null) {
      selected.value = null;
      editor.clearTarget();
      editor.clearSelection();
      if (canEdit.value) {
        symbolPointer.value = true;
        symbolState.onPointerDown(point, false, true);
      } else {
        symbolState.select(symbol.id);
      }

      return;
    }
    symbolState.select(null);
  }
  editor.onPointerDown(point, screen, button, alt, shift);
}

function onCanvasPointerMove(point: MapPoint, screen: { x: number; y: number }, alt: boolean, shift: boolean): void {
  if (mode.value === 'route') return;
  if (mode.value === 'edit' && footprintHandleDrag.value !== null) {
    const drag = footprintHandleDrag.value;
    symbolState.setFootprintHandle(drag.index, drag.side, point, !alt);

    return;
  }
  if (mode.value === 'edit' && footprintDrag.value !== null) {
    symbolState.setFootprintPoint(footprintDrag.value, point);

    return;
  }
  if (mode.value === 'edit' && symbolPointer.value) {
    symbolState.onPointerMove(point);

    return;
  }
  editor.onPointerMove(point, screen, alt, shift);
}

function onCanvasDoubleClick(point: MapPoint): void {
  if (mode.value === 'edit' && symbolState.footprintEditing.value) {
    // Как у области: двойной клик завершает рисование. Удаление вершины —
    // Delete или кнопкой в панели, чтобы случайный двойной клик не съедал точку.
    if (symbolState.footprintAnchors.value.length >= 3) symbolState.finishFootprint();

    return;
  }
  editor.onDoubleClick(point);
}

function onCanvasPointerUp(point: MapPoint): void {
  if (mode.value === 'route') return;
  if (mode.value === 'edit' && footprintHandleDrag.value !== null) {
    footprintHandleDrag.value = null;

    return;
  }
  if (mode.value === 'edit' && footprintDrag.value !== null) {
    footprintDrag.value = null;

    return;
  }
  if (mode.value === 'edit' && symbolPointer.value) {
    symbolPointer.value = false;
    symbolState.onPointerUp();

    return;
  }
  if (mode.value === 'edit' && editor.tool.value === 'recognize') {
    const pressed = recognitionPress.value;
    const moved = editor.isMoved.value;
    recognitionPress.value = null;
    editor.onPointerUp(point);
    if (pressed === null || moved) return;
    if (recognition.state.isPicking) {
      recognition.sampleAt(point);
    } else {
      recognition.toggleAt(point);
    }

    return;
  }
  const moved = editor.isMoved.value;
  editor.onPointerUp(point);
  if (mode.value === 'view' && !moved) selectPlaceAt(point);
}

/**
 * Клик в просмотре открывает поселение-штамп или площадное место.
 *
 * Ленты, поверхности и пустое место остаются без технической карточки:
 * редактор уже отфильтровал их в выборе места.
 */
function selectPlaceAt(point: MapPoint): void {
  const symbol = symbolState.hitTest(point);
  if (symbol === null) return;
  const nodeId = symbol.nodeId;
  selected.value = nodeId === null || nodeId === undefined ? null : { kind: 'node', id: nodeId };
}

function onResize(size: MapSize): void {
  editor.resize(size);
}

function onBaseSize(size: MapSize): void {
  const current = variant.value;
  if (!current || size.width <= 0 || size.height <= 0) return;
  draftState.setVariantBaseSize(current.id, size.width, size.height);
}

function onRecognitionCreated(count: number): void {
  notice.value = `Создано объектов: ${count}`;
}

function selectHit(hit: MapHit | null): void {
  selected.value = hit;
  if (hit !== null) editor.clearSelection();
}

function openNode(nodeId: number): void {
  const symbol = draft.value?.symbols.find((candidate) => candidate.nodeId === nodeId) ?? null;
  if (symbol !== null) {
    selected.value = null;
    editor.clearTarget();
    editor.clearSelection();
    symbolState.select(symbol.id);

    return;
  }
  nodeTargetId.value = nodeId;
  pendingPoint.value = null;
  nodeOpen.value = true;
}

function openArea(areaId: number): void {
  areaTargetId.value = areaId;
  pendingPath.value = null;
  areaOpen.value = true;
}

function openLine(lineId: number): void {
  lineTargetId.value = lineId;
  pendingLine.value = null;
  pendingLineDefaults.value = null;
  lineOpen.value = true;
}

function openGroup(groupId: number): void {
  groupTargetId.value = groupId;
  groupOpen.value = true;
}

function submitGroup(edit: MapGroupEdit): void {
  const groupId = groupTargetId.value;
  if (groupId === null) return;
  const memberIds = groupMembers.value.map((area) => area.id);
  draftState.beginHistory();
  try {
    if (edit.groupLabel !== null) draftState.updateGroup(groupId, edit.groupLabel);
    if (memberIds.length > 0 && Object.keys(edit.fields).length > 0) {
      draftState.updateAreas(memberIds, edit.fields);
    }
  } finally {
    draftState.endHistory();
  }
  groupOpen.value = false;
}

function ungroupArea(areaId: number): void {
  draftState.setAreaGroup(areaId, null);
}

function openVariant(variantId: number | null): void {
  variantTargetId.value = variantId;
  suggestedScale.value = null;
  variantOpen.value = true;
}

function editHit(hit: MapHit): void {
  if (hit.kind === 'node') openNode(hit.id);
  else if (hit.kind === 'area') openArea(hit.id);
  else openLine(hit.id);
}

function removeHit(hit: MapHit): void {
  if (hit.kind === 'node') draftState.removeNode(hit.id);
  else if (hit.kind === 'area') draftState.removeArea(hit.id);
  else draftState.removeLine(hit.id);
  editor.clearTarget();
  selected.value = null;
}

/** Удаляет всё массовое выделение одним шагом истории. */
function deleteSelection(): void {
  const ids = editor.selectedIds.value;
  if (ids.length === 0) return;
  draftState.removeAreas(ids);
  editor.clearSelection();
  editor.clearTarget();
  selected.value = null;
}

function moveSelected(direction: -1 | 1): void {
  if (selected.value?.kind === 'area') draftState.moveArea(selected.value.id, direction);
  else if (selected.value?.kind === 'line') draftState.moveLine(selected.value.id, direction);
}

function submitNode(edit: MapNodeEdit): void {
  const target = nodeTarget.value;
  if (target) {
    draftState.updateNode(target.id, edit);
  } else if (pendingPoint.value && variant.value) {
    const nodeId = draftState.addNode(edit, variant.value.id, pendingPoint.value);
    selected.value = { kind: 'node', id: nodeId };
  }
  nodeOpen.value = false;
  pendingPoint.value = null;
}

/** Переход из карточки точки в штамп города без сохранения правок точки. */
function makeCityFromDialog(nodeId: number): void {
  nodeOpen.value = false;
  openCityFromNode(nodeId);
}

/**
 * Открывает создание поселения: узел и спрайт будут созданы вместе.
 *
 * @param point Мировая точка основания.
 * @param assetId Выбранный спрайт или null для города по умолчанию.
 */
async function openSettlementCreate(point: MapPoint, assetId: number | null = null): Promise<void> {
  if (symbolState.items.value.length === 0) await symbolState.load();
  const asset =
    assetId === null
      ? mapSettlementService.defaultAsset(symbolState.items.value)
      : (symbolState.items.value.find((candidate) => candidate.id === assetId) ?? null);
  settlementPoint.value = point;
  settlementAssetId.value = asset?.id ?? null;
  settlementOpen.value = true;
}

/**
 * Создаёт поселение одним объектом.
 *
 * @param edit Поля места и спрайта.
 */
function submitSettlement(edit: MapSettlementEdit): void {
  const point = settlementPoint.value;
  const currentVariant = variant.value;
  const asset = symbolState.items.value.find((candidate) => candidate.id === edit.symbol.assetId) ?? null;
  if (point === null || currentVariant === null || asset === null || asset.filePublicId === null) return;
  const meta = (asset.meta ?? {}) as MapSymbolMeta;
  const result = draftState.addSettlement(
    edit.node,
    {
      assetId: asset.id,
      assetPublicId: asset.filePublicId,
      assetMeta: meta,
      scale: mapSettlementService.scaleOf(meta, edit.symbol.height),
      rotation: mapSettlementService.rotationOf(edit.symbol.rotation),
      mirror: edit.symbol.mirror,
      ...symbolDefaults(meta),
    },
    currentVariant.id,
    point,
  );
  settlementOpen.value = false;
  settlementPoint.value = null;
  settlementAssetId.value = null;
  symbolState.select(result.symbolId);
  editor.setTool('view');
}

/**
 * Меняет поселение одним объектом.
 *
 * @param edit Поля места и спрайта.
 */
function updateSettlement(edit: MapSettlementEdit): void {
  const node = settlementNode.value;
  const symbol = settlementSymbol.value;
  if (node === null || symbol === null) return;
  const asset = symbolState.items.value.find((candidate) => candidate.id === edit.symbol.assetId) ?? null;
  if (asset === null || asset.filePublicId === null) return;
  const meta = (asset.meta ?? {}) as MapSymbolMeta;
  draftState.updateSettlement(node.id, edit.node, {
    assetId: asset.id,
    assetPublicId: asset.filePublicId,
    assetMeta: meta,
    scale: mapSettlementService.scaleOf(meta, edit.symbol.height),
    rotation: mapSettlementService.rotationOf(edit.symbol.rotation),
    mirror: edit.symbol.mirror,
    footprint: edit.symbol.clearFootprint ? null : (symbol.footprint ?? null),
    footprintHandles: edit.symbol.clearFootprint ? null : (symbol.footprintHandles ?? null),
  });
}

/** Удаляет выбранное поселение вместе со спрайтом. */
function removeSettlement(): void {
  const node = settlementNode.value;
  if (node === null) return;
  draftState.removeSettlement(node.id);
  symbolState.select(null);
  selected.value = null;
}

/** Открывает штамп города из инструмента «Город». */
function openCityStamp(point: MapPoint): void {
  cityPoint.value = point;
  cityNodeId.value = null;
  cityAreaId.value = null;
  cityName.value = '';
  cityIcon.value = 'mdi-city';
  cityDefaults.value = mapCityStampService.defaults(cityIcon.value);
  cityOpen.value = true;
}

/** «Сделать городом»: переиспользует узел, сохраняя ссылку и описание. */
function openCityFromNode(nodeId: number): void {
  if (!editing.value) return;
  const node = draft.value?.nodes.find((candidate) => candidate.id === nodeId);
  const current = draft.value;
  const currentVariantId = variant.value?.id;
  if (!node || !current || currentVariantId === undefined) return;
  const placement = node.placements.find(
    (candidate) => candidate.variantId === currentVariantId && candidate.isPresent,
  );
  if (!placement) return;
  const area = current.areas.find((candidate) => candidate.nodeId === node.id) ?? null;
  const shape =
    area?.shapes.find((candidate) => candidate.variantId === currentVariantId && candidate.isPresent) ?? null;
  const contour = shape ? mapGeometryService.flattenContour(shape.path, shape.handles ?? []) : [];
  const centroid = contour.length >= 3 ? mapGeometryService.polygonCentroid(contour) : null;
  cityPoint.value = centroid ?? [placement.x, placement.y];
  cityNodeId.value = node.id;
  cityAreaId.value = area?.id ?? null;
  cityName.value = node.name;
  cityIcon.value = node.icon || 'mdi-city';
  cityDefaults.value =
    area && contour.length >= 3 ? footprintDefaults(contour) : mapCityStampService.defaults(cityIcon.value);
  cityOpen.value = true;
}

/** Параметры существующего пятна: радиус по габариту, изрезанность по умолчанию. */
function footprintDefaults(contour: MapPoint[]): MapCityDefaults {
  const xs = contour.map((point) => point[0]);
  const ys = contour.map((point) => point[1]);
  const radius = Math.round(Math.max(Math.max(...xs) - Math.min(...xs), Math.max(...ys) - Math.min(...ys)) / 2);

  return { radius, irregularity: mapCityStampService.defaults('mdi-city').irregularity };
}

/** Ставит город: узел, области и группа одним шагом истории. */
function applyCityStamp(options: MapCityOptions): void {
  const currentVariant = variant.value;
  const center = cityPoint.value;
  if (!currentVariant || !center) return;
  draftState.beginHistory();
  try {
    let nodeId = cityNodeId.value;
    if (nodeId === null) {
      nodeId = draftState.addNode(placeEdit(options), currentVariant.id, center);
    } else {
      const node = draft.value?.nodes.find((candidate) => candidate.id === nodeId) ?? null;
      if (node === null) {
        nodeId = draftState.addNode(placeEdit(options), currentVariant.id, center);
      } else {
        draftState.updateNode(nodeId, {
          name: options.name,
          shortInfo: node.shortInfo,
          publicInfo: node.publicInfo ?? '',
          gmInfo: node.gmInfo ?? '',
          linkedMapId: node.linkedMapId,
          linkedMap: node.linkedMap,
          icon: options.icon,
        });
      }
    }
    const built = mapCityStampService.build({ ...options, center, nodeId });
    const footprint = built[0];
    if (footprint === undefined) return;
    const targetArea = cityAreaId.value;
    if (targetArea !== null) {
      draftState.updateArea(targetArea, footprint.edit);
      draftState.setAreaPath(targetArea, currentVariant.id, footprint.path);
      selected.value = { kind: 'area', id: targetArea };
    } else {
      const areaId = draftState.addArea(footprint.edit, currentVariant.id, footprint.path);
      if (areaId !== 0) {
        const groupId = draftState.addGroup(options.name);
        if (groupId !== 0) draftState.setAreaGroup(areaId, groupId);
        selected.value = { kind: 'area', id: areaId };
      }
    }
  } finally {
    draftState.endHistory();
  }
  cityOpen.value = false;
  cityPoint.value = null;
  cityNodeId.value = null;
  cityAreaId.value = null;
  editor.setTool('view');
}

function placeEdit(options: MapCityOptions): MapNodeEdit {
  return {
    name: options.name,
    shortInfo: '',
    publicInfo: '',
    gmInfo: '',
    linkedMapId: null,
    linkedMap: null,
    icon: options.icon,
  };
}

function submitArea(edit: MapAreaEdit): void {
  const currentVariant = variant.value;
  if (!currentVariant) return;
  const target = areaTarget.value;
  const shape = target ? target.shapes.find((candidate) => candidate.variantId === currentVariant.id) : null;
  const path = shape?.path ?? pendingPath.value ?? [];
  const contour = shape ? mapGeometryService.flattenContour(shape.path, shape.handles ?? []) : path;
  const centroid = contour.length >= 3 ? mapGeometryService.polygonCentroid(contour) : null;
  let nodeId = edit.nodeId;

  if (edit.place !== null) {
    if (nodeId !== null) {
      draftState.updateNode(nodeId, edit.place);
    } else if (centroid !== null) {
      nodeId = draftState.addNode(edit.place, currentVariant.id, centroid);
    }
  } else if (nodeId !== null) {
    draftState.removeNode(nodeId);
    nodeId = null;
  }

  const nextEdit: MapAreaEdit = { ...edit, nodeId };
  if (target) {
    draftState.updateArea(target.id, nextEdit);
  } else if (pendingPath.value) {
    const areaId = draftState.addArea(nextEdit, currentVariant.id, pendingPath.value);
    selected.value = { kind: 'area', id: areaId };
    editor.setTool('view');
  }
  areaOpen.value = false;
  pendingPath.value = null;
}

function submitLine(edit: MapLineEdit): void {
  const target = lineTarget.value;
  if (target) {
    draftState.updateLine(target.id, edit);
  } else if (pendingLine.value && variant.value) {
    const lineId = draftState.addLine(edit, variant.value.id, pendingLine.value);
    selected.value = { kind: 'line', id: lineId };
    editor.setTool('view');
    editor.focusLineVertex(lineId, pendingLine.value.length - 1);
  }
  lineOpen.value = false;
  pendingLine.value = null;
  pendingLineDefaults.value = null;
}

function submitVariant(edit: MapVariantEdit): void {
  const target = variantTarget.value;
  if (target) {
    draftState.updateVariant(target.id, edit);
  } else {
    selectedVariantId.value = draftState.addVariant(edit);
  }
  variantOpen.value = false;
  suggestedScale.value = null;
}

function removeNode(nodeId: number): void {
  draftState.removeNode(nodeId);
  nodeOpen.value = false;
  selected.value = null;
}

function removeArea(areaId: number): void {
  draftState.removeArea(areaId);
  areaOpen.value = false;
  selected.value = null;
}

function removeLine(lineId: number): void {
  draftState.removeLine(lineId);
  lineOpen.value = false;
  selected.value = null;
}

function removeVariant(variantId: number): void {
  draftState.removeVariant(variantId);
  variantOpen.value = false;
  if (selectedVariantId.value === variantId) {
    selectedVariantId.value = null;
  }
}

function submitSettings(meta: MapMeta): void {
  draftState.updateMeta(meta);
  settingsOpen.value = false;
}

function applyCalibration(millimetersPerPixel: number): void {
  calibrationOpen.value = false;
  openVariant(variant.value?.id ?? null);
  suggestedScale.value = millimetersPerPixel;
}

function openCalibration(): void {
  mode.value = 'edit';
  cancelDrafts();
  editor.setTool('calibrate');
}

function openBackdrop(): void {
  mode.value = 'edit';
  openVariant(variant.value?.id ?? null);
}

function openHelp(): void {
  helpOpen.value = true;
}

function cancelDrafts(): void {
  pendingLineDefaults.value = null;
  editor.cancelDraft();
}

function branchLine(): void {
  const line =
    lineTarget.value ??
    (selected.value?.kind === 'line' ? draft.value?.lines.find((item) => item.id === selected.value?.id) : null);
  if (!line || !variant.value) return;
  const target = editor.activeTarget.value;
  const index = target?.kind === 'line-vertex' && target.id === line.id ? target.index : line.points.length - 1;
  const point = line.points[index];
  if (!point) return;
  pendingLineDefaults.value = {
    color: line.segments[index - 1]?.color ?? line.color,
    speed: line.segments[index - 1]?.speed ?? line.speed,
    width: Math.max(1, line.widths[index] ?? 1),
    colorBlend: line.colorBlend ?? 16,
    decor: line.decor ?? {},
  };
  mode.value = 'edit';
  selected.value = { kind: 'line', id: line.id };
  editor.startBranch(point);
}

function undoEdit(): void {
  draftState.undo();
  editor.clearTarget();
  editor.clearSelection();
  selected.value = null;
}

function redoEdit(): void {
  draftState.redo();
  editor.clearTarget();
  editor.clearSelection();
  selected.value = null;
}

async function saveDraft(): Promise<void> {
  notice.value = null;
  const result = await draftState.save(false);
  if (!result) {
    if (conflict.value) conflictOpen.value = true;

    return;
  }
  conflictOpen.value = false;
  selected.value = null;
  detail.resetVariant(result);
  notice.value = 'Карта опубликована';
}

async function overwriteDraft(): Promise<void> {
  conflictOpen.value = false;
  const result = await draftState.save(true);
  if (!result) return;
  selected.value = null;
  detail.resetVariant(result);
  notice.value = 'Карта перезаписана';
}

async function copyDraft(): Promise<void> {
  const result = await draftState.saveAsCopy();
  if (!result) return;
  conflictOpen.value = false;
  selected.value = null;
  detail.resetVariant(result);
  await router.replace({ name: 'MapDetail', params: { id: result.id } });
}

async function archiveCurrent(): Promise<void> {
  if (!window.confirm('Отправить карту в архив? Черновик будет потерян.')) return;
  const archived = await draftState.archive();
  if (archived) openMapList();
}

function refreshFromServer(): void {
  if (dirty.value && !window.confirm('Отменить несохранённые изменения и загрузить карту заново?')) return;
  loadDetail();
}

function discardDraft(): void {
  if (!window.confirm('Отменить все несохранённые изменения?')) return;
  draftState.discard();
  selected.value = null;
  editor.clearSelection();
}

function openSettings(): void {
  mode.value = 'edit';
  settingsOpen.value = true;
}

function openMapList(): void {
  void router.push({ name: 'Maps' });
}

/** Переход по ссылке узла: запоминаем текущую карту для возврата. */
function openLinkedMap(mapId: number): void {
  const current = draft.value;
  if (!current || mapId === current.id) return;
  void router.push({
    name: 'MapDetail',
    params: { id: mapId },
    state: { fromMap: { id: current.id, name: current.name } },
  });
}

/** Возврат на карту, с которой пришли по ссылке. */
function goBackMap(): void {
  const target = backMap.value;
  if (!target) return;
  void router.push({ name: 'MapDetail', params: { id: target.id }, state: {} });
}

/** Читает родителя из state текущей записи истории. */
function syncBackMap(): void {
  const state = window.history.state as { fromMap?: MapLinkBack } | null;
  const from = state?.fromMap;
  const currentId = Number(route.params.id);
  backMap.value =
    from && Number.isFinite(from.id) && from.id !== currentId && from.name.trim() !== ''
      ? { id: from.id, name: from.name }
      : null;
}

async function loadDetail(): Promise<void> {
  const mapId = Number(route.params.id);
  if (!Number.isFinite(mapId)) return;
  if (breadcrumbs.id !== mapId) breadcrumbs.clear();
  const loaded = await detail.load(mapId);
  if (!loaded) return;
  draftState.setBaseline(loaded);
  detail.resetVariant(loaded);
  notice.value = null;
  void breadcrumbs.loadFor(loaded);
}

function onKeydown(event: KeyboardEvent): void {
  if (isTyping(event.target)) return;
  if (mode.value !== 'edit') return;

  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'z') {
    event.preventDefault();
    if (event.shiftKey) redoEdit();
    else undoEdit();

    return;
  }

  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'a' && editor.tool.value === 'view') {
    event.preventDefault();
    editor.selectAllObjects();

    return;
  }

  if (symbolState.footprintEditing.value) {
    if (event.key === 'Enter') {
      event.preventDefault();
      symbolState.finishFootprint();
    } else if (event.key === 'Escape') {
      event.preventDefault();
      symbolState.cancelFootprint();
    } else if (event.key === 'Delete' || event.key === 'Backspace') {
      event.preventDefault();
      removeActiveFootprintPoint();
    }

    return;
  }

  if (symbolState.selectedId.value !== null) {
    if (event.key === 'Delete' || event.key === 'Backspace') {
      event.preventDefault();
      symbolState.removeSelected();

      return;
    }
    if (event.key === 'Escape') {
      event.preventDefault();
      symbolState.select(null);

      return;
    }
    if (['[', ']', '-', '=', '+'].includes(event.key)) {
      event.preventDefault();
      const step = event.shiftKey ? 10 : 2;
      const delta = event.key === '[' || event.key === '-' ? -step : step;
      symbolState.setSelectedHeight(symbolState.selectedHeight.value + delta);

      return;
    }
  }

  if (event.key === '[' || event.key === ']') {
    if (selected.value === null) return;
    if (selected.value.kind !== 'area' && selected.value.kind !== 'line') return;
    event.preventDefault();
    moveSelected(event.key === ']' ? 1 : -1);

    return;
  }

  if (event.key === 'Delete' || event.key === 'Backspace') {
    if (editor.deleteActive()) {
      event.preventDefault();

      return;
    }
    if (editor.selectedIds.value.length > 0) {
      event.preventDefault();
      deleteSelection();

      return;
    }
    if (selected.value !== null) {
      event.preventDefault();
      removeHit(selected.value);
    }

    return;
  }

  if (event.key !== 'Enter' && event.key !== 'Escape') return;
  if (event.key === 'Escape') editor.clearSelection();
  const hasDialog =
    nodeOpen.value ||
    areaOpen.value ||
    lineOpen.value ||
    variantOpen.value ||
    calibrationOpen.value ||
    settingsOpen.value ||
    helpOpen.value;
  if (hasDialog) return;
  if (event.key === 'Enter') editor.finishDraft();
  else {
    if (editor.tool.value === 'ruler') editor.clearRuler();
    cancelDrafts();
  }
}

function isTyping(target: EventTarget | null): boolean {
  if (!(target instanceof HTMLElement)) return false;

  return (
    target instanceof HTMLInputElement ||
    target instanceof HTMLTextAreaElement ||
    target instanceof HTMLSelectElement ||
    target.isContentEditable
  );
}

function onBeforeUnload(event: BeforeUnloadEvent): void {
  if (!dirty.value) return;
  event.preventDefault();
  event.returnValue = '';
}

watch(canEdit, (value) => {
  if (!value && mode.value === 'edit') mode.value = 'view';
});

watch(
  () => draft.value?.name,
  (value) => {
    const current = draft.value;
    if (current && value !== undefined) breadcrumbs.rename(current.id, value);
  },
);

watch(mode, (value) => {
  if (value !== 'edit') {
    editor.cancelDraft();
    // Инструмент рисования остаётся от редактора; в просмотре он превратил бы
    // клик по карте в новый объект, поэтому возвращаем выбор.
    if (editor.tool.value !== 'view') editor.setTool('view');
    pendingLineDefaults.value = null;
    symbolPointer.value = false;
    symbolState.cancel();
    // Технический выбор редактора не должен открываться в просмотре.
    selected.value = null;
  }
  if (value !== 'route') routeState.clear();
});

watch(lineOpen, (value) => {
  if (!value) pendingLineDefaults.value = null;
});

watch(
  () => editor.tool.value,
  (value, previous) => {
    if (previous === 'line' && value !== 'line') pendingLineDefaults.value = null;
    if (previous === 'symbol' && value !== 'symbol') symbolState.cancel();
    if (value === 'symbol' && previous !== 'symbol') void symbolState.load();
  },
);

watch(
  () => route.params.id,
  () => {
    syncBackMap();
    loadDetail();
  },
);

onBeforeRouteLeave(() => {
  if (!dirty.value) return true;

  return window.confirm('На карте есть несохранённые изменения. Уйти без сохранения?');
});

onMounted(() => {
  syncBackMap();
  loadDetail();
  // Спрайты засева нужны и в просмотре: лес рисуется без входа в «Штампы».
  void symbolState.load();
  window.addEventListener('beforeunload', onBeforeUnload);
  window.addEventListener('keydown', onKeydown);
});

onUnmounted(() => {
  breadcrumbs.clear();
  window.removeEventListener('beforeunload', onBeforeUnload);
  window.removeEventListener('keydown', onKeydown);
});
</script>

<template>
  <v-container fluid class="d-flex flex-column map-page">
    <Teleport to="#editor-actions" defer>
      <v-btn
        v-if="backMap"
        variant="tonal"
        size="small"
        prepend-icon="mdi-arrow-left"
        :title="`Вернуться на «${backMap.name}»`"
        @click="goBackMap"
      >
        {{ backMap.name }}
      </v-btn>
    </Teleport>

    <Teleport to="#editor-status" defer>
      <v-chip v-if="loading" size="small" variant="tonal">Загрузка…</v-chip>
      <v-chip v-if="draft && !canEdit" size="small" variant="tonal" color="info">Только просмотр</v-chip>
    </Teleport>

    <Teleport to="#editor-mode" defer>
      <v-chip
        v-if="draft"
        size="small"
        variant="tonal"
        :color="draft.visibility === 'public' ? 'success' : 'warning'"
        :prepend-icon="draft.visibility === 'public' ? 'mdi-earth' : 'mdi-lock-outline'"
      >
        {{ draft.visibility === 'public' ? 'Публичная' : 'Приватная' }}
      </v-chip>
    </Teleport>

    <MapToolbar
      v-model:mode="mode"
      :tool="editor.tool.value"
      :variant-id="selectedVariantId"
      :variants="draft?.variants ?? []"
      :can-edit="canEdit"
      :saving="saving"
      :dirty="dirty"
      :draft-size="draftSize"
      :can-undo="draftState.canUndo.value"
      :can-redo="draftState.canRedo.value"
      :labels="showAreaLabels"
      :map-kind="draft?.kind ?? 'art'"
      @update:tool="editor.setTool($event)"
      @update:variant-id="detail.selectVariant($event)"
      @toggle-labels="showAreaLabels = !showAreaLabels"
      @fit="editor.fitToView()"
      @zoom="editor.zoomBy($event)"
      @refresh="refreshFromServer"
      @save="saveDraft"
      @discard="discardDraft"
      @create-variant="openVariant(null)"
      @edit-variant="openVariant(variant?.id ?? null)"
      @calibrate="openCalibration"
      @finish-draft="editor.finishDraft()"
      @cancel-draft="cancelDrafts"
      @settings="openSettings"
      @backdrop="openBackdrop"
      @help="openHelp"
      @undo="undoEdit"
      @redo="redoEdit"
    />

    <div v-if="editor.hint.value" class="text-caption text-medium-emphasis mt-2">
      {{ editor.hint.value }}
    </div>
    <div v-if="mode === 'edit' && editor.selectedIds.value.length > 0" class="d-flex flex-wrap align-center ga-2 mt-1">
      <v-chip size="small" color="primary" variant="tonal"> Выбрано: {{ editor.selectedIds.value.length }} </v-chip>
      <v-btn size="small" color="error" variant="tonal" prepend-icon="mdi-delete" @click="deleteSelection">
        Удалить
      </v-btn>
      <v-btn size="small" variant="text" @click="editor.clearSelection()">Снять</v-btn>
      <span class="text-caption text-medium-emphasis">
        Shift+рамка — выделить пачку, Shift+клик — добавить или убрать
      </span>
    </div>

    <v-alert v-if="loadError" type="error" variant="tonal" class="mt-3">
      {{ loadError }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="refreshFromServer">Повторить</v-btn>
      </template>
    </v-alert>
    <v-alert v-else-if="saveError" type="error" variant="tonal" class="mt-3">
      {{ saveError }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="draftState.clearError()">Скрыть</v-btn>
      </template>
    </v-alert>

    <div class="map-workbench mt-3">
      <div class="map-workbench__canvas">
        <MapCanvas
          :map="draft"
          :variant="variant"
          :viewport="editor.viewport.value"
          :revision="draftState.revision.value"
          :show-labels="showAreaLabels"
          :selected="selected"
          :selected-target="editor.activeTarget.value"
          :selected-ids="editor.selectedIds.value"
          :marquee="editor.marquee.value"
          :live-drag="editor.liveDrag.value"
          :selected-symbol-id="symbolState.selectedId.value"
          :footprint-editing="symbolState.footprintEditing.value"
          :footprint-zone="symbolState.footprintZone.value"
          :footprint-preview="symbolState.footprintPreview.value"
          :footprint-anchors="symbolState.footprintAnchors.value"
          :footprint-handles="symbolState.footprintHandlesWorld.value"
          :footprint-active="footprintActive"
          :live-symbol="symbolState.liveSymbol.value"
          :symbol-tick="symbolState.tick.value"
          :route="routeState.route.value"
          :draft-area="editor.draftArea.value"
          :draft-line="editor.draftLine.value"
          :rect-points="editor.rectPoints.value"
          :calibration-points="editor.calibrationPoints.value"
          :ruler-points="editor.rulerPoints.value"
          :ruler-label="rulerLabel"
          :tool="editor.tool.value"
          :cursor="editor.cursor.value"
          @pointer-down="onCanvasPointerDown"
          @pointer-move="onCanvasPointerMove"
          @pointer-up="onCanvasPointerUp"
          @pointer-dblclick="onCanvasDoubleClick"
          @wheel="editor.zoomAt"
          @resize="onResize"
          :recognition-mask="previewMask"
          :recognition-paths="previewPaths"
          :recognition-excluded="previewExcluded"
          :sprite-assets="spriteAssets"
          :clip-world="mode !== 'edit'"
          :editing="editing"
          :view-mode="mode === 'view'"
          @base-size="onBaseSize"
        />
        <MapInfoPanel
          v-if="draft && viewPlace"
          class="map-workbench__info"
          :map="draft"
          :selected="viewPlace"
          :active-index="null"
          :editing="false"
          view-only
          @close="selectHit(null)"
          @open-linked-map="openLinkedMap"
        />
      </div>

      <div v-if="mode !== 'view'" class="map-workbench__panel">
        <MapSymbolPanel
          v-if="mode === 'edit' && draft && editor.tool.value === 'symbol'"
          :items="symbolState.items.value"
          :loading="symbolState.loading.value"
          :error="symbolState.error.value"
          :asset="symbolState.asset.value"
          :brush-group="symbolState.brushGroup.value"
          :selected="symbolState.selected.value"
          :scale="symbolState.scale.value"
          :rotation="symbolState.rotation.value"
          :mirror="symbolState.mirror.value"
          :spacing="symbolState.spacing.value"
          :areas="scatterAreas"
          :scatter-options="scatterOptions"
          :scatter-result="symbolState.lastScatter.value"
          @pick="symbolState.pick"
          @pick-group="symbolState.pickGroup"
          @reload="symbolState.load"
          @set-scale="symbolState.setScale"
          @set-rotation="symbolState.setRotation"
          @set-mirror="symbolState.setMirror"
          @set-spacing="symbolState.setSpacing"
          @update-selected="symbolState.updateSelected"
          @remove="symbolState.removeSelected"
          @deselect="symbolState.select(null)"
          @scatter="onScatter"
        />
        <MapSidebar
          v-else-if="mode === 'edit' && draft && editor.tool.value !== 'recognize'"
          :map="draft"
          :variant="variant"
          :selected="selected"
          @select="selectHit"
          @edit="editHit"
          @create="editor.setTool($event)"
          @edit-group="openGroup"
          @ungroup="ungroupArea"
        />
        <MapRecognitionPanel
          v-if="mode === 'edit' && draft && editor.tool.value === 'recognize'"
          :recognition="recognition"
          :map-fill-opacity="draft.fillOpacity"
          :disabled="!canEdit"
          @created="onRecognitionCreated"
        />
        <MapRoutePanel
          v-if="mode === 'route'"
          :from="routeState.from.value"
          :to="routeState.to.value"
          :route="routeState.route.value"
          :error="routeState.error.value"
          :loading="false"
          @build="routeState.build"
          @clear="routeState.clear"
        />
        <v-card
          v-if="editor.tool.value === 'ruler' && editor.rulerPoints.value.length > 0"
          variant="outlined"
          class="mt-3"
        >
          <v-card-title class="text-body-2">Линейка</v-card-title>
          <v-card-text class="text-body-2">
            <div>Точек: {{ editor.rulerPoints.value.length }}</div>
            <div>{{ rulerLabel ?? 'Кликните вторую точку' }}</div>
          </v-card-text>
          <v-card-actions>
            <v-btn size="small" variant="text" @click="editor.clearRuler()">Очистить</v-btn>
          </v-card-actions>
        </v-card>
        <MapInfoPanel
          v-if="draft && selected"
          class="mt-3"
          :map="draft"
          :selected="selected"
          :active-index="activeLineIndex"
          :editing="editing"
          @edit="editHit"
          @remove="removeHit"
          @branch="branchLine"
          @smooth="editor.smoothLine()"
          @corner="editor.cornerLine()"
          @width="(lineId, index, width) => draftState.setLineWidth(lineId, index, width)"
          @uniform-width="(lineId, width) => draftState.setLineWidthAll(lineId, width)"
          @raise="moveSelected(1)"
          @lower="moveSelected(-1)"
          @close="selectHit(null)"
          @open-linked-map="openLinkedMap"
          @make-city="openCityFromNode"
        />
        <v-alert v-else-if="mode !== 'edit' && !loading" type="info" variant="tonal" class="mt-3">
          Выберите место, объект, поверхность или ленту на карте.
        </v-alert>
      </div>
    </div>

    <MapSymbolInspector
      v-if="mode === 'edit' && symbolState.selected.value && !(settlementSymbol && settlementNode)"
      v-model:open="symbolInspectorOpen"
      :symbol="symbolState.selected.value"
      :height="symbolState.selectedHeight.value"
      :footprint-editing="symbolState.footprintEditing.value"
      :footprint-zone="symbolState.footprintZone.value"
      :can-save-template="symbolState.canSaveTemplate.value"
      :template-saving="symbolState.templateSaving.value"
      @set-height="symbolState.setSelectedHeight"
      @update-selected="symbolState.updateSelected"
      @remove="symbolState.removeSelected"
      @deselect="symbolState.select(null)"
      @begin-footprint="symbolState.beginFootprint"
      @fit-footprint="onFitFootprint"
      @finish-footprint="symbolState.finishFootprint"
      @cancel-footprint="symbolState.cancelFootprint"
      @clear-footprint="symbolState.clearFootprint"
      @save-template="onSaveSymbolTemplate"
      @smooth-footprint="symbolState.smoothFootprint"
      @corner-footprint="symbolState.cornerFootprint"
      @reset-footprint="symbolState.resetFootprintDraft"
      @remove-footprint-point="removeActiveFootprintPoint"
    />

    <MapSettlementInspector
      v-if="mode === 'edit' && settlementSymbol && settlementNode"
      v-model:open="settlementInspectorOpen"
      :node="settlementNode"
      :symbol="settlementSymbol"
      :height="symbolState.selectedHeight.value"
      :assets="settlementAssets"
      :map-options="mapOptions"
      :footprint-editing="symbolState.footprintEditing.value"
      :can-save-template="symbolState.canSaveTemplate.value"
      :template-saving="symbolState.templateSaving.value"
      :submitting="saving"
      @update="updateSettlement"
      @remove="removeSettlement"
      @deselect="symbolState.select(null)"
      @update-selected="symbolState.updateSelected"
      @begin-footprint="symbolState.beginFootprint"
      @fit-footprint="onFitFootprint"
      @finish-footprint="symbolState.finishFootprint"
      @cancel-footprint="symbolState.cancelFootprint"
      @clear-footprint="symbolState.clearFootprint"
      @save-template="onSaveSettlementTemplate"
      @smooth-footprint="symbolState.smoothFootprint"
      @corner-footprint="symbolState.cornerFootprint"
      @reset-footprint="symbolState.resetFootprintDraft"
      @remove-footprint-point="removeActiveFootprintPoint"
    />

    <MapNodeDialog
      v-model:open="nodeOpen"
      :node="nodeTarget"
      :map-options="mapOptions"
      :submitting="saving"
      :can-make-city="draft?.kind !== 'region' && nodeTarget !== null && !nodeTargetHasArea"
      @submit="submitNode"
      @remove="removeNode"
      @make-city="makeCityFromDialog"
    />

    <MapAreaDialog
      v-model:open="areaOpen"
      :area="areaTarget"
      :node="areaTargetNode"
      :groups="draft?.groups ?? []"
      :map-options="mapOptions"
      :map-fill-opacity="draft?.fillOpacity ?? MAP_FILL_OPACITY.default"
      :submitting="saving"
      :sprite-assets="spriteAssets"
      @submit="submitArea"
      @remove="removeArea"
    />

    <MapCityDialog
      v-model:open="cityOpen"
      :name="cityName"
      :icon="cityIcon"
      :defaults="cityDefaults"
      :submitting="saving"
      @submit="applyCityStamp"
    />

    <MapSettlementDialog
      v-model:open="settlementOpen"
      :assets="settlementAssets"
      :map-options="mapOptions"
      :submitting="saving"
      :initial-asset-id="settlementAssetId"
      @submit="submitSettlement"
    />

    <MapGroupDialog
      v-model:open="groupOpen"
      :group="groupTarget"
      :members="groupMembers"
      :map-fill-opacity="draft?.fillOpacity ?? MAP_FILL_OPACITY.default"
      :submitting="saving"
      @submit="submitGroup"
    />

    <MapLineDialog
      v-model:open="lineOpen"
      :line="lineTarget"
      :defaults="lineDefaults"
      :map-fill-opacity="draft?.fillOpacity ?? MAP_FILL_OPACITY.default"
      :submitting="saving"
      @submit="submitLine"
      @remove="removeLine"
    />

    <MapVariantDialog
      v-model:open="variantOpen"
      :variant="variantTarget"
      :can-delete="(draft?.variants.length ?? 0) > 1"
      :submitting="saving"
      :suggested-millimeters-per-pixel="suggestedScale"
      @submit="submitVariant"
      @remove="removeVariant"
    />

    <MapCalibrationDialog
      v-model:open="calibrationOpen"
      :pixels="calibrationPixels"
      :submitting="false"
      @apply="applyCalibration"
    />

    <MapSettingsDialog
      v-if="draft"
      v-model:open="settingsOpen"
      :map="draft"
      :submitting="false"
      @submit="submitSettings"
      @archive="archiveCurrent"
    />

    <MapConflictDialog
      v-model:open="conflictOpen"
      :conflict="conflict"
      :saving="saving"
      @overwrite="overwriteDraft"
      @copy="copyDraft"
    />

    <MapHelpDialog v-model:open="helpOpen" />

    <NoticeSnackbar :model-value="notice !== null" :text="notice ?? ''" @update:model-value="notice = null" />
  </v-container>
</template>

<style scoped>
.map-page {
  /* Высота = окно минус топбар и нижние панели: страница не оставляет
     пустоту под картой и не зависит от числа строк над рабочим столом. */
  height: calc(100dvh - var(--v-layout-top) - var(--v-layout-bottom));
  min-height: 0;
}

.map-workbench {
  display: flex;
  gap: 16px;
  flex: 1 1 auto;
  min-height: 320px;
}

.map-workbench__canvas {
  position: relative;
  flex: 1 1 auto;
  min-width: 0;
}

.map-workbench__info {
  position: absolute;
  top: 12px;
  right: 12px;
  z-index: 2;
  width: min(320px, calc(100% - 24px));
  max-height: calc(100% - 24px);
  overflow-y: auto;
}

.map-workbench__panel {
  flex: 0 0 320px;
  max-width: 320px;
  overflow-y: auto;
}
</style>
