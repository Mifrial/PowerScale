<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, toRaw, watch } from 'vue';
import type { CanvasPoint } from '@/modules/Roleplay/Map/Dto/CanvasPoint';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapArea } from '@/modules/Roleplay/Map/Dto/MapArea';
import type { MapAreaDecor, MapAreaSeeding } from '@/modules/Roleplay/Map/Dto/MapAreaDecor';
import type { MapEditTarget } from '@/modules/Roleplay/Map/Dto/MapEditTarget';
import type { MapAreaShape } from '@/modules/Roleplay/Map/Dto/MapAreaShape';
import type { MapHandle } from '@/modules/Roleplay/Map/Dto/MapHandle';
import type { MapMountainDepth } from '@/modules/Roleplay/Map/Dto/MapMountainDepth';
import type { MapHit } from '@/modules/Roleplay/Map/Dto/MapHit';
import type { MapLine } from '@/modules/Roleplay/Map/Dto/MapLine';
import type { MapNode } from '@/modules/Roleplay/Map/Dto/MapNode';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapRoute } from '@/modules/Roleplay/Map/Dto/MapRoute';
import type { MapSize } from '@/modules/Roleplay/Map/Dto/MapSize';
import type { MapSymbol, MapSymbolContourZone } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapVariant } from '@/modules/Roleplay/Map/Dto/MapVariant';
import type { MapViewport } from '@/modules/Roleplay/Map/Dto/MapViewport';
import type { MapToolMode } from '@/modules/Roleplay/Map/Enum/MapToolMode';
import type { RibbonEdges, RibbonLayout } from '@/modules/Roleplay/Map/Service/MapRibbonService';
import type { MapDecorPoint, MapSeedPoint } from '@/modules/Roleplay/Map/Service/MapDecorService';
import type { MapGroundProfile } from '@/modules/Roleplay/Map/Service/MapGroundPainter';
import type { MapAreaEdge } from '@/modules/Roleplay/Map/Service/MapAreaEdge';
import type { SurfaceMaskBounds } from '@/modules/Roleplay/Map/Service/MapSurfaceMaskPainter';
import type { MapSeedPass, MapSeedTree } from '@/modules/Roleplay/Map/Service/MapSeedingPainter';
import { symbolLocalToWorld } from '@/modules/Roleplay/Map/Service/MapSymbolPainter';
import type { MapSpriteAsset } from '@/modules/Roleplay/Map/Dto/MapSpriteAsset';
import { MAP_CANVAS_CONFIG } from '@/modules/Roleplay/Map/Constant/Canvas/MAP_CANVAS_CONFIG';
import { MAP_AREA_STROKE } from '@/modules/Roleplay/Map/Constant/Map/MAP_AREA_STROKE';
import {
  MAP_PLACE_SYMBOL,
  placeKindOfIcon,
  placeLodOf,
  placeSymbolWidth,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_PLACE_SYMBOL';
import { MAP_SYMBOL_ZONE_COLORS, mapSymbolSizeOf } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import type { MapFootprintHandle } from '@/modules/Roleplay/Map/Composables/useMapSymbols';
import {
  MAP_SEEDING_DEFAULTS,
  MAP_SEEDING_LINE_CLEARANCE,
  MAP_SEEDING_LINE_CLEARANCE_RATIO,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SEEDING';
import { MAP_RECOGNITION } from '@/modules/Roleplay/Map/Constant/Map/MAP_RECOGNITION';
import { MAP_TERRAIN_SEAM } from '@/modules/Roleplay/Map/Constant/Map/MAP_TERRAIN_SEAM';
import { terrainFeatherPixels } from '@/modules/Roleplay/Map/Utils/terrainFeather';
import {
  mapDecorPainter,
  mapDecorService,
  mapGeometryService,
  mapGroundPainter,
  mapAreaEdge,
  mapSurfaceMaskPainter,
  mapLinePainter,
  mapRenderService,
  mapRibbonService,
  mapNodeIconService,
  mapPlaceSymbolPainter,
  mapSymbolPainter,
  mapTrampledPainter,
  mapSeedingPainter,
} from '@/modules/Roleplay/Map/init';
import { getFileApi } from '@/modules/Core/File/init';
import { mixHex } from '@/modules/Roleplay/Map/Utils/color';

const props = defineProps<{
  map: MapDetail | null;
  variant: MapVariant | null;
  viewport: MapViewport;
  /** Счётчик правок черновика: холст не наблюдает карту глубоко. */
  revision: number;
  /** Показывать подписи всех областей, а не только крупных. */
  showLabels: boolean;
  selected: MapHit | null;
  selectedTarget: MapEditTarget | null;
  /** Массовое выделение объектов (Shift+рамка). */
  selectedIds: number[];
  /** Текущая рамка выделения в мировых координатах. */
  marquee: { start: MapPoint; end: MapPoint } | null;
  /** Объект под перетаскиванием: рисуется поверх без пересборки статичного слоя. */
  liveDrag: MapHit | null;
  /** Выбранный штамп. */
  selectedSymbolId: number | null;
  /** Рисуется новый контур: старый не показываем. */
  footprintEditing: boolean;
  /** Какая зона редактируется: основание или передний план. */
  footprintZone: MapSymbolContourZone;
  /** Черновик контура в мировых координатах. */
  footprintPreview: MapPoint[];
  /** Вершины черновика в мировых координатах. */
  footprintAnchors: MapPoint[];
  /** Ручки Безье по вершинам черновика. */
  footprintHandles: MapFootprintHandle[];
  /** Активная вершина: её ручки ярче. */
  footprintActive: number | null;
  /** Штамп под перетаскиванием: динамический слой рисует его поверх. */
  liveSymbol: MapSymbol | null;
  /** Счётчик движения штампа: перерисовка без пересборки статичного слоя. */
  symbolTick: number;
  route: MapRoute | null;
  draftArea: MapPoint[];
  draftLine: MapPoint[];
  rectPoints: MapPoint[];
  calibrationPoints: MapPoint[];
  rulerPoints: MapPoint[];
  rulerLabel: string | null;
  tool: MapToolMode;
  cursor: string;
  recognitionMask: HTMLCanvasElement | null;
  recognitionPaths: MapPoint[][];
  recognitionExcluded: boolean[];
  /** Спрайты библиотеки для засева областей. */
  spriteAssets: MapSpriteAsset[];
  /** Просмотр: всё, что вышло за мир, обрезается краем карты. */
  clipWorld: boolean;
  /** Открыт редактор: технические ручки, рамки и черновики не рисуются вне его. */
  editing: boolean;
  /** Вкладка просмотра: точки узлов и кольца ссылок — техничка, их нет. */
  viewMode: boolean;
}>();

const emit = defineEmits<{
  'pointer-down': [point: MapPoint, screen: CanvasPoint, button: number, alt: boolean, shift: boolean];
  'pointer-move': [point: MapPoint, screen: CanvasPoint, alt: boolean, shift: boolean];
  'pointer-up': [point: MapPoint, screen: CanvasPoint];
  'pointer-dblclick': [point: MapPoint];
  wheel: [screen: CanvasPoint, deltaY: number];
  resize: [size: MapSize];
  'base-size': [size: MapSize];
}>();

const wrapper = ref<HTMLDivElement | null>(null);
const canvas = ref<HTMLCanvasElement | null>(null);
const baseImage = ref<HTMLImageElement | null>(null);
const hoverPoint = ref<MapPoint | null>(null);
/** Узел под курсором в просмотре: подсвечиваем только то, у чего есть описание. */
const hoveredNodeId = ref<number | null>(null);
let hoverHitPoint: MapPoint | null = null;
let hoverHitMap: MapDetail | null = null;
let hoverHitVariant: MapVariant | null = null;
let hoverHitRevision = -1;
let hoverHitScale = 0;
/** Штампы-поселения по ревизии: фильтр не перебирает все штампы на каждом кадре. */
let hoverSymbolsMap: MapDetail | null = null;
let hoverSymbolsRevision = -1;
let hoverSymbolsCache: MapSymbol[] = [];
let resizeObserver: ResizeObserver | null = null;
let frame = 0;
let flowFrame = 0;
let lastFlowDraw = 0;
let drawTime = 0;
let lastSize: MapSize = { width: 0, height: 0 };
let staticCanvas: HTMLCanvasElement | null = null;
let labelCanvas: HTMLCanvasElement | null = null;
let decorCanvas: HTMLCanvasElement | null = null;
/** Занятые подписи кадра: пересекающиеся не рисуем, иначе центр карты — каша. */
let labelBoxes: { x: number; y: number; width: number; height: number }[] = [];
let staticDirty = true;
let paintedStatic = false;
/** Объект, для которого статичный слой уже пересобран без него. */
let livePainted = '';
let staticViewport: MapViewport | null = null;
let staticSize: MapSize = { width: 0, height: 0 };
/** Пауза после последнего движения вида: тогда слой собирается начисто. */
let settleTimer: ReturnType<typeof setTimeout> | null = null;
/** Указатель зажат на холсте: отличает протяжку вида от перетаскивания объекта. */
let pointerDown = false;
/** Идёт именно панорама/зум указателем: непрерывное движение держит прошлый слой. */
let panGestureActive = false;
/** Идёт серия щелчков колеса: чёткую картину ждём до затишья. */
let wheelActive = false;
/** Начало серии движения вида: ограничивает максимальное ожидание колеса. */
let settleStartedAt = 0;
/** Мировой кэш 1×: закрывает полосу, которую открыл жест. */
let worldCanvas: HTMLCanvasElement | null = null;
let worldDirty = true;
let worldScale = 0;
/** Отложенная сборка кэша: не отбираем кадр у первого жеста. */
let worldTask: number | null = null;
let worldTaskIdle = false;
/**
 * Вид и размер кадра для сборки слоя.
 *
 * Обычная сборка берёт текущий вид, мировой кэш — свой фиксированный: функций
 * отрисовки много, и таскать им второй набор параметров дороже, чем подменить
 * источник на время одного прохода.
 */
let viewOverride: MapViewport | null = null;
let sizeOverride: MapSize | null = null;
const view = (): MapViewport => viewOverride ?? props.viewport;
const viewSize = (): MapSize => sizeOverride ?? lastSize;
const canvasCursor = computed(() => (props.viewMode && hoveredNodeId.value !== null ? 'pointer' : props.cursor));
/** Запас мира вокруг кэша: даже край карты не открывает беж. */
const WORLD_CACHE_MARGIN = 160;
/** Индекс областей по id: без него каждый контур искал себя в списке заново. */
const areaIndex = new Map<number, MapArea>();
let areaIndexSource: MapArea[] | null = null;
let areaIndexRevision = -1;
interface AreaGeometry {
  path: MapPoint[];
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
}
interface AreaGeometryEntry {
  shape: MapAreaShape;
  pathRef: MapPoint[];
  handlesRef: MapHandle[];
  geometry: AreaGeometry;
  path2d: Path2D;
  blocker: DecorBlocker;
  /** Разложенный декор детерминирован: пересчитывается только при смене декора. */
  decorRef?: MapAreaDecor | null;
  decorPoints?: MapDecorPoint[];
  /** Готовый засев после вырезания рек и объектов: не фильтруем на каждый кадр. */
  seedingSurface?: SeedPointCache;
  seedingObject?: SeedPointCache;
}
interface SeedPointCache {
  ref: MapAreaSeeding;
  revision: number;
  /** Видимая рамка: от неё зависит набор вырезаемых рек и объектов. */
  rectKey: string;
  /** Контур, по которому разложен засев: у поверхности — выеденный. */
  pathRef: MapPoint[];
  edge: number;
  spill: number;
  /** Учитывать ли дороги и реки: переключение меняет набор точек. */
  avoidLines: boolean;
  points: MapSeedPoint[];
}
/** Геометрия и путь кэшируются по области: правка пересобирает только её. */
const areaGeometryCache = new Map<number, AreaGeometryEntry | null>();
/** Выбранная форма варианта: find по shapes на каждом кадре стоил десятки мс. */
const areaShapeCache = new Map<number, { shapes: MapAreaShape[]; length: number; shape: MapAreaShape | null }>();
let geometryVariant: number | null = null;
let geometryMap: MapDetail | null = null;
const sortedCache = new Map<'surface' | 'object', MapArea[]>();
let sortedRevision = -1;
let sortedMap: MapDetail | null = null;
let nodeIdsCache: Set<number> | null = null;
let nodeIdsRevision = -1;
let placeCache: { area: MapArea; node: MapNode; geometry: AreaGeometry }[] = [];
let placeRevision = -1;
let placeVariantId: number | null = null;
let placeMap: MapDetail | null = null;
const reducedMotion = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const flowAvailable = computed(
  () =>
    !reducedMotion &&
    (props.map?.lines ?? []).some(
      (line) => line.variantId === props.variant?.id && line.isPresent && line.decor?.flow?.enabled === true,
    ),
);

/**
 * Сырые данные карты: холст перерисовывается по revision, а обход реактивных
 * прокси на 6000 объектах стоит десятки миллисекунд на кадр. Ссылки
 * обновляются наблюдателем, а не читаются из props на каждую область.
 */
let renderMap: MapDetail | null = null;
let renderVariant: MapVariant | null = null;
const rawMap = (): MapDetail | null => renderMap;
const rawVariant = (): MapVariant | null => renderVariant;
/** Лента под перетаскиванием: её тело не попадает в статичный слой. */
const liveLineId = (): number | null => (props.liveDrag?.kind === 'line' ? props.liveDrag.id : null);
/** Область под перетаскиванием: её фигура и декор не попадают в статичный слой. */
const liveAreaId = (): number | null => (props.liveDrag?.kind === 'area' ? props.liveDrag.id : null);

const worldWidth = (): number => props.variant?.baseFile?.width ?? MAP_CANVAS_CONFIG.fallbackWidth;

const worldHeight = (): number => props.variant?.baseFile?.height ?? MAP_CANVAS_CONFIG.fallbackHeight;

const toScreen = (point: MapPoint): CanvasPoint => ({
  x: point[0] * props.viewport.scale + props.viewport.offsetX,
  y: point[1] * props.viewport.scale + props.viewport.offsetY,
});

const toWorld = (screen: CanvasPoint): MapPoint => [
  (screen.x - props.viewport.offsetX) / props.viewport.scale,
  (screen.y - props.viewport.offsetY) / props.viewport.scale,
];

const areaNodeIds = (): Set<number> => {
  if (nodeIdsCache !== null && nodeIdsRevision === props.revision) return nodeIdsCache;
  const ids = new Set<number>();
  for (const area of rawMap()?.areas ?? []) {
    if (area.nodeId !== null) ids.add(area.nodeId);
  }
  nodeIdsCache = ids;
  nodeIdsRevision = props.revision;

  return ids;
};

/** Индекс областей: строится один раз на ревизию черновика. */
function ensureAreaIndex(): Map<number, MapArea> {
  const areas = rawMap()?.areas ?? [];
  if (areaIndexSource === areas && areaIndexRevision === props.revision) return areaIndex;
  areaIndex.clear();
  for (const area of areas) areaIndex.set(area.id, area);
  areaIndexSource = areas;
  areaIndexRevision = props.revision;

  return areaIndex;
}

const sortedAreas = (layer: 'surface' | 'object'): MapArea[] => {
  ensureAreaIndex();
  if (sortedRevision !== props.revision || sortedMap !== rawMap()) {
    sortedCache.clear();
    sortedRevision = props.revision;
    sortedMap = rawMap();
  }
  const cached = sortedCache.get(layer);
  if (cached !== undefined) return cached;
  const list = (rawMap()?.areas ?? [])
    .filter((area) => area.layer === layer)
    .slice()
    .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id);
  sortedCache.set(layer, list);

  return list;
};

const sortedLines = () => {
  const variant = rawVariant();
  if (!variant) return [];

  return (rawMap()?.lines ?? [])
    .filter((line) => line.variantId === variant.id && line.isPresent && line.points.length >= 2)
    .slice()
    .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id);
};

const placements = (): Record<number, MapPoint> => {
  const map = rawMap();
  const variant = rawVariant();
  if (!map || !variant) return {};

  return mapGeometryService.placementPoints(map.nodes, variant.id);
};

/** Смена карты или варианта сбрасывает кэш целиком. */
function ensureGeometryScope(): void {
  const variantId = rawVariant()?.id ?? null;
  const map = rawMap();
  if (geometryVariant === variantId && geometryMap === map) return;
  areaGeometryCache.clear();
  areaShapeCache.clear();
  geometryVariant = variantId;
  geometryMap = map;
}

/** Форма варианта с кэшем: повторный поиск нужен только при смене набора форм. */
function resolveShape(area: MapArea, variantId: number): MapAreaShape | null {
  const shapes = area.shapes;
  const cached = areaShapeCache.get(area.id);
  if (cached !== undefined && cached.shapes === shapes && cached.length === shapes.length) {
    if (cached.shape === null) return null;

    return cached.shape.isPresent ? cached.shape : null;
  }
  let found: MapAreaShape | null = null;
  for (let index = 0; index < shapes.length; index += 1) {
    const candidate = shapes[index];
    if (candidate.variantId === variantId && candidate.isPresent) {
      found = candidate;

      break;
    }
  }
  areaShapeCache.set(area.id, { shapes, length: shapes.length, shape: found });

  return found;
}

function geometryOf(area: MapArea): AreaGeometry | null {
  ensureGeometryScope();
  const variant = rawVariant();
  const shape = variant ? resolveShape(area, variant.id) : null;
  const cached = areaGeometryCache.get(area.id);
  if (cached !== undefined) {
    const fresh =
      cached === null
        ? shape === null
        : shape !== null &&
          cached.shape === shape &&
          cached.pathRef === shape.path &&
          cached.handlesRef === (shape.handles ?? []);
    if (fresh) return cached === null ? null : cached.geometry;
  }
  if (!shape) {
    areaGeometryCache.set(area.id, null);

    return null;
  }

  const paths = shape.path;
  const handles = shape.handles ?? [];
  const path = mapGeometryService.flattenContour(paths, handles);
  if (path.length < 3) {
    areaGeometryCache.set(area.id, null);

    return null;
  }
  let minX = Number.POSITIVE_INFINITY;
  let minY = Number.POSITIVE_INFINITY;
  let maxX = Number.NEGATIVE_INFINITY;
  let maxY = Number.NEGATIVE_INFINITY;
  for (const [x, y] of path) {
    if (x < minX) minX = x;
    if (y < minY) minY = y;
    if (x > maxX) maxX = x;
    if (y > maxY) maxY = y;
  }
  const geometry: AreaGeometry = { path, minX, minY, maxX, maxY };
  const path2d = new Path2D();
  tracePath(path2d, path);
  const blocker: DecorBlocker = { polygon: path, minX, minY, maxX, maxY, kind: 'object', erase: true, path2d };
  areaGeometryCache.set(area.id, { shape, pathRef: paths, handlesRef: handles, geometry, path2d, blocker });

  return geometry;
}

function geometryEntryOf(area: MapArea): AreaGeometryEntry | null {
  geometryOf(area);
  const entry = areaGeometryCache.get(area.id);

  return entry === undefined ? null : entry;
}

const areaShapeOf = (areaId: number): MapAreaShape | null => {
  const variant = rawVariant();
  const area = ensureAreaIndex().get(areaId);
  if (!variant || !area) return null;

  return area.shapes.find((candidate) => candidate.variantId === variant.id && candidate.isPresent) ?? null;
};

const flatShapeOf = (areaId: number): MapPoint[] | null => {
  const area = ensureAreaIndex().get(areaId);

  return area === undefined ? null : (geometryOf(area)?.path ?? null);
};

/** Области-места с привязанным узлом: кэш на ревизию и вариант. */
function placeEntries(): { area: MapArea; node: MapNode; geometry: AreaGeometry }[] {
  const map = rawMap();
  const variant = rawVariant();
  if (!map || !variant) return [];
  if (placeRevision === props.revision && placeVariantId === variant.id && placeMap === map) return placeCache;

  const entries: { area: MapArea; node: MapNode; geometry: AreaGeometry }[] = [];
  for (const area of map.areas) {
    if (area.nodeId === null) continue;
    const node = map.nodes.find((candidate) => candidate.id === area.nodeId);
    if (!node) continue;
    const geometry = geometryOf(area);
    if (geometry === null) continue;
    entries.push({ area, node, geometry });
  }
  placeCache = entries;
  placeRevision = props.revision;
  placeVariantId = variant.id;
  placeMap = map;

  return placeCache;
}

/** Штамп, явно связанный с узлом. */
function settlementOfNode(nodeId: number | null | undefined): MapSymbol | null {
  if (nodeId === null || nodeId === undefined) return null;

  return rawMap()?.symbols.find((symbol) => symbol.nodeId === nodeId) ?? null;
}

/**
 * Штамп-поселение у точки: на регионе он заменяет процедурный знак и иконку.
 *
 * Допуск — 0.7 ширины и 0.8 роста: основание штампа стоит чуть ниже точки
 * узла, а вручную поставленный штамп может быть сдвинут в сторону, поэтому
 * проверяем окрестность, а не точное совпадение. Это запасной путь для
 * старых данных; у связанных штампов используется `settlementOfNode`.
 */
function settlementAt(point: MapPoint): { symbol: MapSymbol; width: number } | null {
  const map = rawMap();
  if (!map || map.kind !== 'region') return null;

  let best: MapSymbol | null = null;
  let bestDistance = Number.POSITIVE_INFINITY;
  for (const symbol of map.symbols ?? []) {
    if (symbol.assetMeta.kind !== 'settlement') continue;
    const size = mapSymbolSizeOf(symbol.assetMeta) * (symbol.scale / 100);
    const dx = Math.abs(symbol.x - point[0]);
    const dy = Math.abs(symbol.y - point[1]);
    if (dx > size * 0.7 || dy > size * 0.8) continue;
    const distance = Math.hypot(dx, dy);
    if (distance < bestDistance) {
      best = symbol;
      bestDistance = distance;
    }
  }

  if (best === null) return null;

  return { symbol: best, width: mapSymbolSizeOf(best.assetMeta) * (best.scale / 100) };
}

/** У узла есть что показать в просмотре, кроме имени. */
function nodeHasInfo(node: MapNode): boolean {
  return node.shortInfo.trim() !== '' || (node.publicInfo ?? '').trim() !== '' || node.linkedMap !== null;
}

/** Штампы связанных поселений: фильтр по узлам кэшируется на ревизию карты. */
function hoverSymbols(): MapSymbol[] {
  const map = rawMap();
  if (map === null) return [];
  if (map === hoverSymbolsMap && hoverSymbolsRevision === props.revision) return hoverSymbolsCache;

  const byNode = new Map<number, MapSymbol>();
  for (const symbol of map.symbols ?? []) {
    if (symbol.nodeId === null || symbol.nodeId === undefined) continue;
    byNode.set(symbol.nodeId, symbol);
  }
  hoverSymbolsCache = map.nodes.filter(nodeHasInfo).flatMap((node) => {
    const symbol = byNode.get(node.id);

    return symbol === undefined ? [] : [symbol];
  });
  hoverSymbolsMap = map;
  hoverSymbolsRevision = props.revision;

  return hoverSymbolsCache;
}

/** Штамп поселения, на который наведён курсор в просмотре. */
function hoveredStamp(): MapSymbol | null {
  const id = hoveredNodeId.value;
  if (id === null || !props.viewMode) return null;

  return hoverSymbols().find((symbol) => symbol.nodeId === id) ?? null;
}

/** Узел под курсором: штамп-поселение, площадное место или точка. */
function hoveredNodeAt(point: MapPoint, map: MapDetail, scale: number): number | null {
  const symbol = mapSymbolPainter.hitTest(hoverSymbols(), point);
  if (symbol !== null) return symbol.nodeId ?? null;

  for (const { node, geometry } of placeEntries()) {
    if (!nodeHasInfo(node)) continue;
    if (point[0] < geometry.minX || point[0] > geometry.maxX) continue;
    if (point[1] < geometry.minY || point[1] > geometry.maxY) continue;
    if (mapGeometryService.pointInPolygon(point, geometry.path)) return node.id;
  }

  // Точка без пятна: попадание по экранному радиусу знака.
  const points = placements();
  const linked = areaNodeIds();
  const tolerance = MAP_CANVAS_CONFIG.nodeHitRadius / (scale || 1);
  for (const node of map.nodes) {
    if (!nodeHasInfo(node) || linked.has(node.id)) continue;
    const nodePoint = points[node.id];
    if (!nodePoint) continue;
    if (Math.hypot(point[0] - nodePoint[0], point[1] - nodePoint[1]) <= tolerance) return node.id;
  }

  return null;
}

function resetHoverHit(): void {
  hoverHitPoint = null;
  hoverHitMap = null;
  hoverHitVariant = null;
  hoverHitRevision = -1;
  hoverHitScale = 0;
}

function clearHoverTarget(): void {
  if (hoveredNodeId.value !== null) hoveredNodeId.value = null;
  resetHoverHit();
}

/**
 * Пересчитывает узел под курсором не чаще раза на изменение точки и вида.
 *
 * Подсветка живёт в динамическом слое: статичная сцена не пересобирается,
 * а hit-test фильтруется до поселений и мест с описанием.
 */
function updateHoverTarget(): void {
  if (!props.viewMode) {
    clearHoverTarget();

    return;
  }
  const point = hoverPoint.value;
  const map = rawMap();
  const variant = rawVariant();
  if (point === null || map === null || variant === null) {
    clearHoverTarget();

    return;
  }
  const scale = props.viewport.scale || 1;
  if (
    hoverHitPoint !== null &&
    hoverHitPoint[0] === point[0] &&
    hoverHitPoint[1] === point[1] &&
    hoverHitMap === map &&
    hoverHitVariant === variant &&
    hoverHitRevision === props.revision &&
    hoverHitScale === scale
  ) {
    return;
  }
  hoverHitPoint = [point[0], point[1]];
  hoverHitMap = map;
  hoverHitVariant = variant;
  hoverHitRevision = props.revision;
  hoverHitScale = scale;
  const nodeId = hoveredNodeAt(point, map, scale);
  if (hoveredNodeId.value !== nodeId) hoveredNodeId.value = nodeId;
}

interface WorldRect {
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
}

/** Видимый прямоугольник мира: по нему отсекаются области и декор. */
function visibleWorldRect(): WorldRect {
  const scale = view().scale || 1;

  return {
    minX: -view().offsetX / scale,
    minY: -view().offsetY / scale,
    maxX: (viewSize().width - view().offsetX) / scale,
    maxY: (viewSize().height - view().offsetY) / scale,
  };
}

function intersects(geometry: AreaGeometry, rect: WorldRect, margin: number): boolean {
  return (
    geometry.maxX >= rect.minX - margin &&
    geometry.minX <= rect.maxX + margin &&
    geometry.maxY >= rect.minY - margin &&
    geometry.minY <= rect.maxY + margin
  );
}

const selectedArea = (): { id: number; path: MapPoint[]; handles: MapHandle[] } | null => {
  if (props.selected?.kind !== 'area') return null;
  const shape = areaShapeOf(props.selected.id);
  if (!shape) return null;

  return { id: props.selected.id, path: shape.path, handles: shape.handles ?? [] };
};

const selectedLine = (): MapLine | null => {
  if (props.selected?.kind !== 'line') return null;

  return rawMap()?.lines.find((line) => line.id === props.selected?.id) ?? null;
};

function scheduleDraw(): void {
  if (frame !== 0) return;
  frame = requestAnimationFrame((timestamp) => {
    frame = 0;
    draw(timestamp);
  });
}

/** Помечает статичный слой устаревшим и перерисовывает сцену. */
function invalidateStatic(): void {
  staticDirty = true;
  worldDirty = true;
  scheduleDraw();
}

/**
 * Чёткая перерисовка после движения вида.
 *
 * Пока тянут карту или крутят колесо, показываем прошлый слой: сдвинутый при
 * панораме и растянутый при зуме. Полная пересборка леса на каждый кадр
 * съедала бы больше времени, чем сам жест.
 */
const REPAINT_DELAY = 120;
/**
 * Пауза внутри жеста: указатель замер, но кнопка ещё зажата.
 *
 * Жёсткая пересборка в этот момент не тормозит движение — двигать нечего, —
 * зато качество подтягивается, не дожидаясь отпускания. Непрерывную протяжку
 * по-прежнему не трогаем: таймер сбрасывается каждым движением.
 */
const PAUSE_REPAINT_DELAY = 260;
/** Колесо не имеет события конца: держим слой дольше, чтобы не ловить паузы между щелчками. */
const WHEEL_REPAINT_DELAY = 260;
/** Предел ожидания при непрерывном колесе: дольше прошлый слой не держим. */
const REPAINT_MAX_WAIT = 900;

function cancelSettleRepaint(): void {
  if (settleTimer === null) return;
  clearTimeout(settleTimer);
  settleTimer = null;
}

/** Слой растянут: его масштаб не совпадает с текущим видом. */
function layerScaleStale(): boolean {
  return staticViewport !== null && Math.abs(props.viewport.scale - staticViewport.scale) > 1e-6;
}

/**
 * Задержка чёткой пересборки для текущего положения.
 *
 * Непрерывная протяжка без пауз держит прошлый кадр. Исключение — растянутый
 * после зума слой: он мыльный целиком, поэтому серия ограничена предельным
 * ожиданием, как у колеса. После первой чёткой сборки масштабы совпадают, и
 * дальше обычная протяжка снова ждёт паузы или отпускания.
 */
function settleDelay(elapsed: number): number {
  if (panGestureActive) {
    return layerScaleStale()
      ? Math.max(0, Math.min(PAUSE_REPAINT_DELAY, REPAINT_MAX_WAIT - elapsed))
      : PAUSE_REPAINT_DELAY;
  }

  return wheelActive ? Math.max(0, Math.min(WHEEL_REPAINT_DELAY, REPAINT_MAX_WAIT - elapsed)) : REPAINT_DELAY;
}

/**
 * Откладывает чёткую пересборку до затишья.
 *
 * Непрерывное движение сбрасывает таймер: слой тянется за указателем. Пауза
 * внутри протяжки (или серия щелчков колеса) даёт чёткий кадр, не дожидаясь
 * отпускания. У колеса нет события конца, поэтому серия ограничена предельным
 * ожиданием.
 */
function scheduleSettleRepaint(): void {
  cancelSettleRepaint();
  const now = performance.now();
  if (settleStartedAt === 0) settleStartedAt = now;
  const delay = settleDelay(now - settleStartedAt);
  settleTimer = setTimeout(() => {
    settleTimer = null;
    settleStartedAt = 0;
    wheelActive = false;
    staticDirty = true;
    scheduleDraw();
  }, delay);
}

function startFlow(): void {
  if (flowFrame !== 0 || !flowAvailable.value || !isCanvasVisible()) return;
  // Пока тянут объект, каждый кадр уже занят динамикой: анимация ряби только
  // добавляет второй полный проход отрисовки и удваивает время кадра.
  if (props.liveDrag !== null) return;
  lastFlowDraw = 0;
  flowFrame = requestAnimationFrame(flowTick);
}

function stopFlow(): void {
  if (flowFrame === 0) return;
  cancelAnimationFrame(flowFrame);
  flowFrame = 0;
}

function flowTick(timestamp: number): void {
  flowFrame = 0;
  // Скрытая панель не тратит кадры: цикл возобновится из resizeCanvas, когда
  // холст снова получит размер.
  if (!flowAvailable.value || document.hidden || !isCanvasVisible()) return;
  // Пока идёт жест, рябь заморожена: drawFlow в такой кадр не рисуется.
  // После паузы в протяжке слой уже чёткий, и рябь может вернуться.
  if (settleTimer !== null) {
    flowFrame = requestAnimationFrame(flowTick);

    return;
  }
  // Ограничение ~66 fps: на 120-Гц экране не удваиваем нагрузку.
  if (timestamp - lastFlowDraw >= 15) {
    lastFlowDraw = timestamp;
    // Рябь не рисует кадр сама: она делит его с панорамой, иначе на карте с
    // рекой выходит два полных draw на один кадр.
    scheduleDraw();
  }
  flowFrame = requestAnimationFrame(flowTick);
}

/** Завершает жест указателя: чёткий слой собирается после него, если ещё нужен. */
function finishPointerGesture(): void {
  if (!pointerDown) return;
  pointerDown = false;
  if (!panGestureActive) return;
  panGestureActive = false;
  // Если пауза внутри протяжки уже дала чёткий кадр, на отпускании его не
  // повторяем: вид с тех пор не менялся.
  if (staticDirty) scheduleSettleRepaint();
}

function onVisibilityChange(): void {
  if (document.hidden) {
    // Вкладку могли скрыть с зажатой кнопкой: pointerup не придёт, и жест
    // остался бы «висящим», блокируя чёткую пересборку.
    finishPointerGesture();
    stopFlow();
  } else {
    startFlow();
  }
}

function draw(timestamp = performance.now()): void {
  drawTime = timestamp;
  const element = canvas.value;
  if (!element) return;
  const context = element.getContext('2d');
  if (!context) return;
  const { width, height } = lastSize;
  if (width === 0 || height === 0) return;
  const dpr = window.devicePixelRatio || 1;

  updateHoverTarget();
  ensureStaticLayer(width, height, dpr);
  labelCanvas = ensureLayer(labelCanvas, width, height, dpr);
  const sizeKept = staticSize.width === width && staticSize.height === height;
  // Пока тянут объект, слой уже собран без него: пересобирать 6000 объектов
  // каждый кадр незачем, двигающийся объект рисуется поверх.
  const live = props.liveDrag;
  const liveKey = live === null ? '' : `${live.kind}:${live.id}`;
  const liveChanged = liveKey !== livePainted;
  if (liveChanged) livePainted = liveKey;
  const liveFrozen = !liveChanged && live !== null;
  // Пока идёт жест, слой не пересобираем: панорама переносит готовый кадр,
  // зум растягивает его. Чёткая картина приходит по затишью — в том числе в
  // паузе с зажатой кнопкой, когда таймер паузы уже сработал.
  const stale = staticDirty && paintedStatic && settleTimer !== null && sizeKept && staticViewport !== null;
  // Смена «живого» объекта важнее растянутого кадра: слой обязан потерять
  // старую фигуру сразу, иначе под новой останется призрак.
  if (staticDirty && !liveFrozen && (!stale || liveChanged)) {
    paintStaticLayer(width, height, dpr);
    paintLabelLayer(width, height, dpr);
    staticDirty = false;
    paintedStatic = true;
    staticViewport = { ...props.viewport };
    staticSize = { width, height };
    scheduleWorldCache();
  }

  context.setTransform(dpr, 0, 0, dpr, 0, 0);
  context.clearRect(0, 0, width, height);
  if (staticCanvas) {
    if (stale && staticViewport) {
      // Под старым кадром — мировой кэш: полоса, которую открыл жест,
      // показывает карту, а не бежевую дыру. Кэш рисуется только в этой полосе.
      compositeStale(context, staticCanvas, width, height);
    } else {
      context.drawImage(staticCanvas, 0, 0, width, height);
    }
  }

  context.save();
  context.translate(props.viewport.offsetX, props.viewport.offsetY);
  context.scale(props.viewport.scale, props.viewport.scale);
  if (props.clipWorld) {
    context.beginPath();
    context.rect(0, 0, worldWidth(), worldHeight());
    context.clip();
  }
  drawLiveLine(context);
  drawLiveArea(context);
  // Во время перетаскивания и движения вида рябь заморожена: рисовать её кадр
  // за кадром бессмысленно, а на картах с десятками рек это лишний проход.
  if (props.liveDrag === null && !stale) drawFlow(context);
  drawSelection(context);
  drawSymbolSelection(context);
  drawFootprintDraft(context);
  drawLiveSymbol(context);
  drawHoverOverlay(context);
  drawMarquee(context);
  drawRecognition(context);
  context.restore();

  context.save();
  if (props.clipWorld) clipWorldScreen(context);
  if (labelCanvas) {
    if (stale && staticViewport) {
      compositeScaled(context, labelCanvas, staticViewport);
    } else {
      context.drawImage(labelCanvas, 0, 0, width, height);
    }
  }
  labelBoxes = [];
  // Площадные места рисуем первыми: подпись города важнее подписей городков.
  drawPlaces(context, dpr);
  drawNodes(context);
  context.restore();
  drawEditorHandles(context);
  drawDraft(context);
}

/** Обрезает экранные подписи по прямоугольнику мира: за краем их не видно. */
function clipWorldScreen(context: CanvasRenderingContext2D): void {
  const scale = props.viewport.scale || 1;
  context.beginPath();
  context.rect(props.viewport.offsetX, props.viewport.offsetY, worldWidth() * scale, worldHeight() * scale);
  context.clip();
}

/** Переносит готовый слой со старого вида на текущий без перерисовки сцены. */
function compositeScaled(context: CanvasRenderingContext2D, layer: HTMLCanvasElement, from: MapViewport): void {
  const ratio = props.viewport.scale / (from.scale || 1);
  context.drawImage(
    layer,
    props.viewport.offsetX - from.offsetX * ratio,
    props.viewport.offsetY - from.offsetY * ratio,
    lastSize.width * ratio,
    lastSize.height * ratio,
  );
}

/**
 * Прошлый кадр и подложка под ним.
 *
 * Кэш нужен только там, где статичный слой не закрывает холст: обычно это
 * узкая полоса, открытая жестом. Раньше он рисовался на весь экран и тут же
 * полностью перекрывался слоем — лишний полноэкранный blit на каждый кадр.
 */
function compositeStale(
  context: CanvasRenderingContext2D,
  layer: HTMLCanvasElement,
  width: number,
  height: number,
): void {
  const from = staticViewport;
  if (from === null) return;
  const ratio = props.viewport.scale / (from.scale || 1);
  const left = props.viewport.offsetX - from.offsetX * ratio;
  const top = props.viewport.offsetY - from.offsetY * ratio;
  const right = left + lastSize.width * ratio;
  const bottom = top + lastSize.height * ratio;
  const coveredLeft = Math.max(0, left);
  const coveredTop = Math.max(0, top);
  const coveredRight = Math.min(width, right);
  const coveredBottom = Math.min(height, bottom);
  const coversScreen =
    coveredLeft <= 0.5 && coveredTop <= 0.5 && coveredRight >= width - 0.5 && coveredBottom >= height - 0.5;
  if (!coversScreen) {
    context.save();
    context.beginPath();
    context.rect(0, 0, width, height);
    // Кэш заходит под край прошлого кадра: иначе антиалиасинг клипа и края
    // растянутого слоя оставляет между ними просвечивающий 1-px шов.
    const overlap = 2;
    const holeLeft = coveredLeft + overlap;
    const holeTop = coveredTop + overlap;
    const holeRight = coveredRight - overlap;
    const holeBottom = coveredBottom - overlap;
    if (holeRight > holeLeft && holeBottom > holeTop) {
      context.rect(holeLeft, holeTop, holeRight - holeLeft, holeBottom - holeTop);
    }
    // Дополнение прямоугольника слоя: кэш остаётся только в открытой полосе.
    context.clip('evenodd');
    if (hasWorldCache()) {
      drawWorldCache(context, width, height);
    } else {
      // Кэш ещё не собран (первый жест после открытия карты или её правки).
      // Растянутый прошлый кадр даёт полосе цвет и фактуру карты: голый беж
      // без областей и декора читался как белая полоса.
      scheduleWorldCache();
      context.drawImage(layer, 0, 0, width, height);
    }
    context.restore();
  }
  compositeScaled(context, layer, from);
}

/** Мировой кэш собран и соответствует текущему масштабу. */
function hasWorldCache(): boolean {
  return !worldDirty && worldScale === worldCacheScale() && worldCanvas !== null;
}

/** Превью распознавания: подсветка пикселей и контуры поверх сцены. */
function drawRecognition(context: CanvasRenderingContext2D): void {
  if (props.recognitionMask === null && props.recognitionPaths.length === 0) return;
  if (props.recognitionMask !== null) {
    context.save();
    context.globalAlpha = MAP_RECOGNITION.preview.maskOpacity;
    context.drawImage(props.recognitionMask, 0, 0, worldWidth(), worldHeight());
    context.restore();
  }
  context.save();
  context.lineWidth = MAP_RECOGNITION.preview.strokeWidth / props.viewport.scale;
  for (let index = 0; index < props.recognitionPaths.length; index += 1) {
    const excluded = props.recognitionExcluded[index] === true;
    tracePolygon(context, props.recognitionPaths[index]);
    if (excluded) {
      // Исключённое пятно заливается серым: на плотной карте пунктира мало,
      // чтобы понять, какие объекты не будут созданы.
      context.fillStyle = MAP_RECOGNITION.preview.excludedFill;
      context.fill();
      context.strokeStyle = MAP_RECOGNITION.preview.excludedStroke;
      const dash = MAP_RECOGNITION.preview.dash / props.viewport.scale;
      context.setLineDash([dash, dash]);
    } else {
      context.strokeStyle = MAP_RECOGNITION.preview.stroke;
      context.setLineDash([]);
    }
    context.stroke();
  }
  context.restore();
}

/** Статичный слой подложки: пересобирается только при изменении сцены. */
function ensureStaticLayer(width: number, height: number, dpr: number): HTMLCanvasElement {
  staticCanvas = ensureLayer(staticCanvas, width, height, dpr);

  return staticCanvas;
}

function ensureLayer(
  existing: HTMLCanvasElement | null,
  width: number,
  height: number,
  dpr: number,
): HTMLCanvasElement {
  const layer = existing ?? document.createElement('canvas');
  const pixelWidth = Math.max(1, Math.round(width * dpr));
  const pixelHeight = Math.max(1, Math.round(height * dpr));
  if (layer.width !== pixelWidth || layer.height !== pixelHeight) {
    layer.width = pixelWidth;
    layer.height = pixelHeight;
    staticDirty = true;
  }

  return layer;
}

/** Меняет размер слоя под текущий кадр, не помечая статичный слой устаревшим. */
function resizeLayer(
  existing: HTMLCanvasElement | null,
  width: number,
  height: number,
  dpr: number,
): HTMLCanvasElement {
  const layer = existing ?? document.createElement('canvas');
  const pixelWidth = Math.max(1, Math.round(width * dpr));
  const pixelHeight = Math.max(1, Math.round(height * dpr));
  if (layer.width !== pixelWidth || layer.height !== pixelHeight) {
    layer.width = pixelWidth;
    layer.height = pixelHeight;
  }

  return layer;
}

/**
 * Фон под статичным слоем: беж, подложка и сетка.
 *
 * Нужен и полной пересборке, и переносу готового слоя при панораме: край,
 * который открыл жест, не должен быть пустым.
 */
function paintBackdrop(context: CanvasRenderingContext2D, width: number, height: number): void {
  context.fillStyle = MAP_CANVAS_CONFIG.backdrop;
  context.fillRect(0, 0, width, height);

  context.save();
  context.translate(view().offsetX, view().offsetY);
  context.scale(view().scale, view().scale);
  // В просмотре запас за краем мира — рабочий материал редактора, а не карта.
  if (props.clipWorld) {
    context.beginPath();
    context.rect(0, 0, worldWidth(), worldHeight());
    context.clip();
  }

  if (baseImage.value) {
    context.drawImage(baseImage.value, 0, 0, worldWidth(), worldHeight());
  } else {
    context.fillStyle = MAP_CANVAS_CONFIG.ground;
    context.fillRect(0, 0, worldWidth(), worldHeight());
  }

  drawGrid(context);
  context.restore();
}

function paintStaticLayer(width: number, height: number, dpr: number): void {
  const layer = ensureStaticLayer(width, height, dpr);
  const context = layer.getContext('2d');
  if (!context) return;

  paintScene(context, width, height, dpr);
}

/** Вся статичная сцена в переданный холст: и экран, и мировой кэш. */
function paintScene(context: CanvasRenderingContext2D, width: number, height: number, dpr: number): void {
  context.setTransform(dpr, 0, 0, dpr, 0, 0);
  context.clearRect(0, 0, width, height);
  paintBackdrop(context, width, height);

  context.save();
  context.translate(view().offsetX, view().offsetY);
  context.scale(view().scale, view().scale);
  // В просмотре запас за краем мира — рабочий материал редактора, а не карта.
  if (props.clipWorld) {
    context.beginPath();
    context.rect(0, 0, worldWidth(), worldHeight());
    context.clip();
  }

  const rect = visibleWorldRect();
  const margin = MAP_TERRAIN_SEAM.margin + MAP_AREA_STROKE.maxWidth / (view().scale || 1);
  // Объекты собираются один раз: их пути рисуются после декора, а их полигоны
  // вырезают деревья из декора поверхности.
  const objectEntries = collectAreaEntries('object', rect, margin);
  drawAreaEntries(context, collectAreaEntries('surface', rect, margin), 'surface');
  // Земля лежит под лентами, тени и кроны — поверх: лес свисает над водой,
  // а мокрый берег и обочина не перекрываются фактурой грунта.
  const hasSurfaceDecor = sortedAreas('surface').some((area) => area.decor?.set || area.decor?.seeding);
  const surfacePasses = drawDecor(
    context,
    'surface',
    width,
    height,
    dpr,
    hasSurfaceDecor ? decorBlockers(objectEntries) : [],
  );
  const symbols = renderMap?.symbols ?? [];
  // Утоптанная земля крупных городов ложится на декор, но под дороги.
  drawTrampledGrounds(context, symbols, props.liveSymbol?.id ?? null, dpr);
  drawLineBodies(context);
  drawAreaEntries(context, objectEntries, 'object');
  // Деревья и штампы сортируются вместе по Y: крона ниже города ложится на
  // него, а лес за городом остаётся под стеной. Тени идут отдельным проходом
  // до крон, чтобы не ложиться на соседние стволы.
  const passes = [...surfacePasses, ...drawDecor(context, 'object', width, height, dpr, decorBlockers([]))];
  const mountains = measureMountains(symbols, props.liveSymbol?.id ?? null);
  drawTreeShadows(context, passes, (x, y) => mapSymbolPainter.frontAt(mountains, x, y));
  drawDepthPasses(context, passes, symbols, props.liveSymbol?.id ?? null, mountains);
  drawRoute(context);
  if (!props.clipWorld) drawWorldFrame(context);
  context.restore();
}

/**
 * Утоптанная земля вокруг штампов.
 *
 * Флаг живёт в штампе; контур — его собственный `footprint` или производный
 * эллипс. Патч кэшируется по форме и масштабу кадра, поэтому в кадре остаётся
 * один `drawImage` на город.
 */
function drawTrampledGrounds(
  context: CanvasRenderingContext2D,
  symbols: MapSymbol[],
  skipId: number | null,
  dpr: number,
): void {
  const pixelScale = Math.max(1, Math.min(4, view().scale));
  const feather = terrainFeatherPixels(view().scale || 1, dpr);
  // Маски площадок живут один кадр: слой декора дальше сбросит кэш сам.
  mapSurfaceMaskPainter.clearMasks();
  for (const symbol of symbols) {
    if (symbol.id === skipId || symbol.trampled !== true) continue;
    const polygon = mapTrampledPainter.contourOf(symbol);
    if (polygon.length < 3) continue;
    const world = polygon.map((point) => symbolLocalToWorld(symbol, point));
    const path = new Path2D();
    tracePath(path, world);
    mapSurfaceMaskPainter.paintClipped(
      context,
      { path, feather, bounds: boundsOfPoints(world), cacheKey: `trampled:${symbol.id}` },
      (layer) => mapTrampledPainter.paint(layer, symbol, polygon, pixelScale),
    );
  }
}

/** Рамка набора точек: по ней режется холст маски. */
function boundsOfPoints(points: MapPoint[]): SurfaceMaskBounds {
  let minX = Number.POSITIVE_INFINITY;
  let minY = Number.POSITIVE_INFINITY;
  let maxX = Number.NEGATIVE_INFINITY;
  let maxY = Number.NEGATIVE_INFINITY;
  for (const [x, y] of points) {
    if (x < minX) minX = x;
    if (y < minY) minY = y;
    if (x > maxX) maxX = x;
    if (y > maxY) maxY = y;
  }

  return { minX, minY, maxX, maxY };
}

/** Масштаб мирового кэша: 1× в координатах мира. */
function worldCacheScale(): number {
  // Кэш живёт один жест и всегда накрыт чётким слоем после затишья: держим
  // его в 1×, не умножая память и blit на DPR.
  return 1;
}

/**
 * Мировой кэш под краем прошлого кадра.
 *
 * Готовый экранный слой не имеет пикселей за своим краем, поэтому панорама
 * показывает под ним мировой кэш. Он собирается в мировом масштабе 1× и живёт
 * до правки карты, а не до сдвига вида.
 */
function drawWorldCache(context: CanvasRenderingContext2D, width: number, height: number): void {
  const cacheScale = worldCacheScale();
  if (worldCanvas === null || worldScale !== cacheScale) {
    scheduleWorldCache();
    paintBackdrop(context, width, height);

    return;
  }

  context.fillStyle = '#ece7db';
  context.fillRect(0, 0, width, height);
  const { scale, offsetX, offsetY } = props.viewport;
  const margin = WORLD_CACHE_MARGIN * scale;
  context.save();
  // Кэш заведомо низкого разрешения: сглаживание только замедляет blit, а
  // чёткая картина приходит по затишью. Края полосы всё равно под слоем.
  context.imageSmoothingEnabled = false;
  context.drawImage(
    worldCanvas,
    offsetX - margin,
    offsetY - margin,
    worldWidth() * scale + margin * 2,
    worldHeight() * scale + margin * 2,
  );
  context.restore();
}

/** Откладывает сборку кэша до простоя: первый жест не должен ждать. */
function scheduleWorldCache(): void {
  if (worldTask !== null || !worldDirty) return;
  worldTaskIdle = typeof window.requestIdleCallback === 'function';
  const build = () => {
    worldTask = null;
    if (!worldDirty) return;
    // Во время жеста полную сцену мира не собираем: кадр останется за ним.
    if (panGestureActive) return;
    paintWorldLayer();
  };
  worldTask = worldTaskIdle ? window.requestIdleCallback(build, { timeout: 600 }) : window.setTimeout(build, 250);
}

/** Снимает отложенную сборку: слой пересоберётся сам или карта закрыта. */
function cancelWorldTask(): void {
  if (worldTask === null) return;
  if (worldTaskIdle) {
    window.cancelIdleCallback(worldTask);
  } else {
    window.clearTimeout(worldTask);
  }
  worldTask = null;
}

/** Собирает мировой кэш: тот же проход сцены, но в фиксированном виде 1×. */
function paintWorldLayer(): void {
  if (!rawMap()) {
    worldCanvas = null;
    worldScale = worldCacheScale();
    worldDirty = false;

    return;
  }

  const scale = worldCacheScale();
  const width = worldWidth() + WORLD_CACHE_MARGIN * 2;
  const height = worldHeight() + WORLD_CACHE_MARGIN * 2;
  worldCanvas = resizeLayer(worldCanvas, width, height, scale);
  worldScale = scale;
  worldDirty = false;
  const context = worldCanvas.getContext('2d');
  if (!context) return;

  viewOverride = { scale: 1, offsetX: WORLD_CACHE_MARGIN, offsetY: WORLD_CACHE_MARGIN };
  sizeOverride = { width, height };
  try {
    paintScene(context, width, height, scale);
  } finally {
    viewOverride = null;
    sizeOverride = null;
  }
}

/**
 * Пунктир мира в редакторе.
 *
 * За краем разрешено рисовать области и ленты, но в просмотре эта часть
 * обрежется. Рамка показывает, где именно пройдёт край карты.
 */
function drawWorldFrame(context: CanvasRenderingContext2D): void {
  const scale = view().scale || 1;
  context.save();
  context.setLineDash([6 / scale, 4 / scale]);
  context.lineWidth = 1.5 / scale;
  context.strokeStyle = 'rgba(32, 122, 160, 0.55)';
  context.strokeRect(0, 0, worldWidth(), worldHeight());
  context.restore();
}

/** Подписи областей в экранных координатах: свой слой поверх ряби. */
function paintLabelLayer(width: number, height: number, dpr: number): void {
  if (!labelCanvas) return;
  const context = labelCanvas.getContext('2d');
  if (!context) return;
  context.setTransform(dpr, 0, 0, dpr, 0, 0);
  context.clearRect(0, 0, width, height);
  drawAreaLabels(context);
}

function drawGrid(context: CanvasRenderingContext2D): void {
  const step = MAP_CANVAS_CONFIG.gridStep;
  context.strokeStyle = 'rgba(60, 60, 60, 0.08)';
  context.lineWidth = 1 / view().scale;
  context.beginPath();
  for (let x = 0; x <= worldWidth(); x += step) {
    context.moveTo(x, 0);
    context.lineTo(x, worldHeight());
  }
  for (let y = 0; y <= worldHeight(); y += step) {
    context.moveTo(0, y);
    context.lineTo(worldWidth(), y);
  }
  context.stroke();
}

interface RenderEntry {
  area: MapArea;
  geometry: AreaGeometry;
  path2d: Path2D;
  blocker: DecorBlocker;
}

/** Видимые области слоя вместе с готовыми путями: один проход на кадр. */
function collectAreaEntries(layer: 'surface' | 'object', rect: WorldRect, margin: number): RenderEntry[] {
  const entries: RenderEntry[] = [];
  const live = liveAreaId();
  for (const area of sortedAreas(layer)) {
    if (area.id === live) continue;
    const entry = geometryEntryOf(area);
    if (!entry || !intersects(entry.geometry, rect, margin)) continue;
    entries.push({ area, geometry: entry.geometry, path2d: entry.path2d, blocker: entry.blocker });
  }

  return entries;
}

/**
 * Выеденная кромка поверхности.
 *
 * Фоновая область на всю карту кромку не трогает: у края мира нет соседа, и
 * срез остаётся ровным.
 */
function surfaceEdgeOf(area: MapArea, geometry: AreaGeometry): MapAreaEdge | null {
  if (coversWorld(geometry)) return null;

  return mapAreaEdge.edgeOf(area.id, geometry.path, mapGroundProfileOf(area.decor));
}

/** Фоновая область на всю карту: у её края нет соседа. */
function coversWorld(geometry: AreaGeometry): boolean {
  return geometry.minX <= 0 && geometry.minY <= 0 && geometry.maxX >= worldWidth() && geometry.maxY >= worldHeight();
}

function drawAreaEntries(context: CanvasRenderingContext2D, entries: RenderEntry[], layer: 'surface' | 'object'): void {
  const map = rawMap();
  if (!map) return;
  const fillBase = map.fillOpacity;
  const scale = view().scale || 1;
  // Одинаково оформленные области рисуются одной пачкой: на 6000 объектах
  // шесть тысяч вызовов fill/stroke стоят сотни миллисекунд. Пачки не
  // сливаются через разные стили, чтобы порядок наложения сохранялся.
  const batches: AreaBatch[] = [];
  const places: AreaBatch[] = [];
  let batch: AreaBatch | null = null;
  let batchKey = '';
  for (const { area, geometry, path2d } of entries) {
    // Пятно места рисуется отдельно: мягкий край без контура, поверх объектов.
    if (area.nodeId !== null) {
      const fillOpacity = mapRenderService.areaFillOpacity(area, fillBase);
      const place = places.find((item) => item.fill === area.color);
      if (place) {
        place.path.addPath(path2d);
      } else {
        places.push({
          path: path2d,
          alpha: fillOpacity / 100,
          fill: area.color,
          stroke: '',
          strokeWidth: 0,
          feathered: false,
          minX: geometry.minX,
          minY: geometry.minY,
          maxX: geometry.maxX,
          maxY: geometry.maxY,
        });
      }
      continue;
    }
    const fillOpacity = mapRenderService.areaFillOpacity(area, fillBase);
    // У поверхностей нет обводки: шов смешивают клочья земли, а не линия.
    // У объектов контур остаётся — дом должен стоять чётко.
    const stroke = layer === 'object' ? (area.stroke ?? '') : '';
    const strokeWidth = area.strokeWidth || MAP_AREA_STROKE.defaultWidth;
    // Фоновая область на всю карту не тает: у края мира нет соседа, и мягкий
    // край открыл бы беж подложки полосой по рамке карты.
    const feathered = layer === 'surface' && !coversWorld(geometry);
    const key = `${area.color}|${fillOpacity}|${stroke}|${strokeWidth}|${feathered ? 'f' : 'r'}`;
    if (batch === null || key !== batchKey) {
      batch = {
        path: new Path2D(),
        alpha: fillOpacity / 100,
        fill: area.color,
        stroke,
        strokeWidth,
        feathered,
        minX: geometry.minX,
        minY: geometry.minY,
        maxX: geometry.maxX,
        maxY: geometry.maxY,
      };
      batchKey = key;
      batches.push(batch);
    }
    batch.path.addPath(layer === 'surface' ? (surfaceEdgeOf(area, geometry)?.path ?? path2d) : path2d);
    batch.minX = Math.min(batch.minX, geometry.minX);
    batch.minY = Math.min(batch.minY, geometry.minY);
    batch.maxX = Math.max(batch.maxX, geometry.maxX);
    batch.maxY = Math.max(batch.maxY, geometry.maxY);
  }
  // Край поверхности тает, а не обрывается: заливка идёт с размытием кромки.
  // Радиус задан в мире и потому умножается на зум: в мировых координатах
  // ширина растушёвки постоянна, и на 9× край не сжимается в резкую нитку.
  const feather = terrainFeatherPixels(scale, window.devicePixelRatio || 1);
  for (const item of batches) {
    if (item.feathered) {
      // Растушёвка задаёт ширину, фактура внутри неё — рисунок стыка.
      mapSurfaceMaskPainter.paint(context, {
        path: item.path,
        color: item.fill,
        alpha: item.alpha,
        feather,
        bounds: { minX: item.minX, minY: item.minY, maxX: item.maxX, maxY: item.maxY },
      });
      continue;
    }
    context.filter = 'none';
    context.globalAlpha = item.alpha;
    context.fillStyle = item.fill;
    context.fill(item.path);
    context.globalAlpha = 1;
    if (item.stroke) {
      context.strokeStyle = item.stroke;
      context.lineWidth = item.strokeWidth / scale;
      context.stroke(item.path);
    }
  }
  context.filter = 'none';
  // Пятно города: только мягкая заливка и внутренняя тень. Контур превращал
  // площадку в наклейку поверх ландшафта.
  for (const place of places) {
    context.globalAlpha = place.alpha;
    context.fillStyle = place.fill;
    context.fill(place.path);
    context.globalAlpha = 1;
    context.save();
    context.clip(place.path);
    context.strokeStyle = 'rgba(58, 48, 38, 0.12)';
    context.lineWidth = 7 / scale;
    context.stroke(place.path);
    context.restore();
  }
}

interface AreaBatch {
  path: Path2D;
  alpha: number;
  fill: string;
  stroke: string;
  strokeWidth: number;
  /** Край заливки тает: у поверхности с соседом. */
  feathered: boolean;
  /** Рамка пачки в мире: по ней режется холст маски. */
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
}

/** Обводит замкнутый контур в путь. */
function tracePath(path: Path2D, points: MapPoint[]): void {
  for (let index = 0; index < points.length; index += 1) {
    const point = points[index];
    if (index === 0) {
      path.moveTo(point[0], point[1]);
    } else {
      path.lineTo(point[0], point[1]);
    }
  }
  path.closePath();
}

interface BlockerGrid {
  minX: number;
  minY: number;
  cell: number;
  cols: number;
  rows: number;
  cells: DecorBlocker[][];
}

/** Равномерная сетка по рамкам блокеров: проверяются только соседи клетки. */
function buildBlockerGrid(blockers: DecorBlocker[]): BlockerGrid | null {
  if (blockers.length === 0) return null;
  let minX = Number.POSITIVE_INFINITY;
  let minY = Number.POSITIVE_INFINITY;
  let maxX = Number.NEGATIVE_INFINITY;
  let maxY = Number.NEGATIVE_INFINITY;
  for (const blocker of blockers) {
    minX = Math.min(minX, blocker.minX);
    minY = Math.min(minY, blocker.minY);
    maxX = Math.max(maxX, blocker.maxX);
    maxY = Math.max(maxY, blocker.maxY);
  }
  // Клетка подбирается по плотности: на разреженной карте крупнее, на плотной
  // мельче, чтобы в одной клетке было 1–3 блокера.
  const span = Math.max(1, maxX - minX) * Math.max(1, maxY - minY);
  const cell = Math.max(8, Math.min(64, Math.sqrt(span / blockers.length) * 1.5));
  const cols = Math.max(1, Math.ceil((maxX - minX) / cell) + 1);
  const rows = Math.max(1, Math.ceil((maxY - minY) / cell) + 1);
  const cells: DecorBlocker[][] = new Array(cols * rows);
  for (let index = 0; index < cells.length; index += 1) cells[index] = [];
  for (const blocker of blockers) {
    const startCol = Math.max(0, Math.min(cols - 1, Math.floor((blocker.minX - minX) / cell)));
    const endCol = Math.max(0, Math.min(cols - 1, Math.floor((blocker.maxX - minX) / cell)));
    const startRow = Math.max(0, Math.min(rows - 1, Math.floor((blocker.minY - minY) / cell)));
    const endRow = Math.max(0, Math.min(rows - 1, Math.floor((blocker.maxY - minY) / cell)));
    for (let row = startRow; row <= endRow; row += 1) {
      for (let col = startCol; col <= endCol; col += 1) cells[row * cols + col].push(blocker);
    }
  }

  return { minX, minY, cell, cols, rows, cells };
}

function insideAnyBlocker(x: number, y: number, grid: BlockerGrid | null): boolean {
  if (grid === null) return false;
  const col = Math.floor((x - grid.minX) / grid.cell);
  const row = Math.floor((y - grid.minY) / grid.cell);
  if (col < 0 || col >= grid.cols || row < 0 || row >= grid.rows) return false;
  for (const blocker of grid.cells[row * grid.cols + col]) {
    if (insideBlocker(x, y, blocker)) return true;
  }

  return false;
}

/**
 * Засев области с вырезанными руслами и домами.
 *
 * Раскладка детерминирована, поэтому результат фильтрации живёт до следующей
 * правки карты. Без кэша каждый кадр панорамы проверял бы тысячи точек заново.
 */
function seededPoints(
  entry: AreaGeometryEntry,
  area: MapArea,
  seeding: MapAreaSeeding,
  edge: number,
  spill: number,
  grid: BlockerGrid | null,
  gridNoLines: BlockerGrid | null,
  layer: 'surface' | 'object',
  rectKey: string,
  path?: MapPoint[],
): MapSeedPoint[] {
  const avoidLines = seeding.avoidLines ?? MAP_SEEDING_DEFAULTS.avoidLines;
  // Лес сажается по выеденной кромке: иначе ровный фронт стволов перекрывает
  // рваный край земли и граница снова читается линией.
  const source = path ?? entry.geometry.path;
  const cached = layer === 'surface' ? entry.seedingSurface : entry.seedingObject;
  if (
    cached !== undefined &&
    cached.ref === seeding &&
    cached.revision === props.revision &&
    cached.rectKey === rectKey &&
    cached.pathRef === source &&
    cached.edge === edge &&
    cached.spill === spill &&
    cached.avoidLines === avoidLines
  ) {
    return cached.points;
  }

  const blockers = avoidLines ? grid : gridNoLines;
  const raw = mapDecorService.seeding(area.id, source, seeding, edge, spill);
  const points = blockers === null ? raw : raw.filter((point) => !insideAnyBlocker(point.x, point.y, blockers));
  const next: SeedPointCache = {
    ref: seeding,
    revision: props.revision,
    rectKey,
    pathRef: source,
    edge,
    spill,
    avoidLines,
    points,
  };
  if (layer === 'surface') {
    entry.seedingSurface = next;
  } else {
    entry.seedingObject = next;
  }

  return points;
}

/** Профиль земли по декору области: лес, луг или сухие поля. */
function mapGroundProfileOf(decor: MapAreaDecor | undefined): MapGroundProfile {
  if (decor?.seeding) return 'canopy';
  const set = decor?.set;
  if (set === 'field') return 'dry';
  if (set === 'tree' || set === 'pine' || set === 'mixed' || set === 'thicket' || set === 'burnt') return 'canopy';

  return 'turf';
}

/** Шаг борозд, px мира: густота декора поля задаёт расстояние между рядами. */
function furrowStep(density: number | undefined): number {
  const value = density !== undefined && density > 0 ? density : 35;

  return Math.max(5, Math.min(16, Math.sqrt(10000 / value) * 0.5));
}

/**
 * Направление борозд: главная ось полигона.
 *
 * Поле пашут вдоль длинной стороны, поэтому угол берётся из формы контура,
 * а не из случайной точки: иначе борозды лежат поперёк участка.
 */
function furrowAngle(polygon: MapPoint[]): number {
  if (polygon.length < 3) return 0;

  let centerX = 0;
  let centerY = 0;
  for (const [x, y] of polygon) {
    centerX += x;
    centerY += y;
  }
  centerX /= polygon.length;
  centerY /= polygon.length;

  let spreadX = 0;
  let spreadY = 0;
  let shear = 0;
  for (const [x, y] of polygon) {
    const dx = x - centerX;
    const dy = y - centerY;
    spreadX += dx * dx;
    spreadY += dy * dy;
    shear += dx * dy;
  }
  if (spreadX + spreadY <= 0) return 0;

  return Math.atan2(2 * shear, spreadX - spreadY) / 2;
}

/**
 * Декор слоя: символы рассыпаются по полигонам и могут выходить за контур.
 *
 * Рисуется в отдельный слой, потому что под реками, дорогами и объектами его
 * надо вырезать. Прямой клип тут не годится: пересекающиеся маски при even-odd
 * снова открывают дырку, поэтому маски стираются `destination-out`.
 */
function drawDecor(
  context: CanvasRenderingContext2D,
  layer: 'surface' | 'object',
  width: number,
  height: number,
  dpr: number,
  blockers: DecorBlocker[],
): MapSeedPass[] {
  const map = rawMap();
  if (!map) return [];

  // Грунт и символы идут общей парой: у каждой области земля лежит под её
  // собственным декором, поэтому порядок наложения областей не ломается.
  const items: {
    ground: {
      areaId: number;
      polygon: MapPoint[];
      path: Path2D;
      edge?: MapAreaEdge;
      /** Цвет заливки на подложке: от него считаются тона земли. */
      baseColor: string;
      profile: MapGroundProfile;
      points: MapSeedPoint[];
      seed: number;
      /** Подложку и борозды режет маска кромки: у поля край уже не ровный. */
      masked: boolean;
      bounds: SurfaceMaskBounds;
    } | null;
    drawing: {
      area: MapArea;
      points: MapDecorPoint[];
      angle: number;
      path: Path2D;
      polygon: MapPoint[];
      bounds: SurfaceMaskBounds;
    } | null;
    /** Смешивать кромку: только природный террейн поверхности. */
    seam: boolean;
  }[] = [];
  const seedings: {
    area: MapArea;
    path: Path2D;
    polygon: MapPoint[];
    baseColor: string;
    points: MapSeedPoint[];
    seed: number;
    shadow: MapAreaSeeding['shadow'];
  }[] = [];
  const rect = visibleWorldRect();
  const margin = 64 / (view().scale || 1) + MAP_TERRAIN_SEAM.margin;
  // Крона может заходить в кадр из-за края: painter отсекает по размеру
  // спрайта, а этот запас страхует тени у самой кромки.
  const visible = {
    minX: rect.minX - margin,
    minY: rect.minY - margin,
    maxX: rect.maxX + margin,
    maxY: rect.maxY + margin,
  };
  // Блокеры строятся по видимым объектам: со сдвигом вида их набор меняется.
  const rectKey = layer === 'surface' ? `${rect.minX}|${rect.minY}|${rect.maxX}|${rect.maxY}` : '';
  // Блокеров тысячи: без сетки фильтрация точек даёт миллионы проверок.
  const grid = buildBlockerGrid(blockers);
  // Засев может не учитывать ленты: у таких областей остаются только дома и
  // поселения. Сетка строится один раз на кадр, как и общая.
  const gridNoLines = buildBlockerGrid(blockers.filter((blocker) => blocker.kind !== 'line'));
  const live = liveAreaId();
  const sprites = new Map(props.spriteAssets.map((asset) => [asset.code, asset]));
  const pixelScale = view().scale * dpr;
  const sizeOf = (code: string) => Number(sprites.get(code)?.meta.size ?? 0) || 26;
  for (const area of sortedAreas(layer)) {
    if (area.id === live) continue;
    const decor = area.decor;
    const entry = geometryEntryOf(area);
    if (!entry || !intersects(entry.geometry, rect, margin)) continue;

    const item: (typeof items)[number] = { ground: null, drawing: null, seam: false };
    // У поверхности край выеден: по нему же сажается декор, иначе его фронт
    // остаётся ровным над рваной землёй.
    const edge = layer === 'surface' && area.nodeId === null ? surfaceEdgeOf(area, entry.geometry) : null;
    if (decor?.set) {
      let layout = entry.decorRef === area.decor ? entry.decorPoints : undefined;
      if (layout === undefined) {
        layout = mapDecorService.layout(area.id, edge?.points ?? entry.geometry.path, area.decor);
        entry.decorRef = area.decor;
        entry.decorPoints = layout;
      }
      // Точка в русле или в доме не даёт дерева: лес не растёт из воды и из стен.
      const points = layout.filter((point) => !insideAnyBlocker(point.x, point.y, grid));
      if (points.length > 0) {
        item.drawing = {
          area,
          points,
          angle: furrowAngle(entry.geometry.path),
          path: edge?.path ?? entry.path2d,
          polygon: entry.geometry.path,
          bounds: {
            minX: entry.geometry.minX,
            minY: entry.geometry.minY,
            maxX: entry.geometry.maxX,
            maxY: entry.geometry.maxY,
          },
        };
      }
    }

    const seeding = decor?.seeding;
    let seedPoints: MapSeedPoint[] = [];
    if (seeding && seeding.sprites.length > 0) {
      let tallest = 0;
      for (const sprite of seeding.sprites) {
        const asset = sprites.get(sprite.code);
        if (asset) tallest = Math.max(tallest, Number(asset.meta.size ?? 0));
      }
      const edgeHeight = tallest * ((seeding.scaleMax || 100) / 100) * 1.1;
      const spill = tallest * ((seeding.scaleMax || 100) / 100) * 0.9;
      seedPoints = seededPoints(
        entry,
        area,
        seeding,
        edgeHeight,
        spill,
        grid,
        gridNoLines,
        layer,
        rectKey,
        edge?.points,
      );
      if (seedPoints.length > 0) {
        const fillOpacity = mapRenderService.areaFillOpacity(area, map.fillOpacity);
        seedings.push({
          area,
          path: entry.path2d,
          polygon: entry.geometry.path,
          baseColor: mixHex(MAP_CANVAS_CONFIG.ground, area.color, fillOpacity / 100),
          points: seedPoints,
          seed: seeding.seed ?? 0,
          shadow: seeding.shadow,
        });
      }
    }

    // Земля лежит под любой заливкой поверхности. На объектах — только под
    // засевом: пятно земли не должно просвечивать сквозь стены и навесы.
    // Площадку поселения не трогаем, у неё своя мягкая тень.
    if (area.nodeId === null && (layer === 'surface' || seeding !== undefined)) {
      const fillOpacity = mapRenderService.areaFillOpacity(area, map.fillOpacity);
      item.ground = {
        areaId: area.id,
        polygon: entry.geometry.path,
        path: edge?.path ?? entry.path2d,
        edge: edge ?? undefined,
        baseColor: mixHex(MAP_CANVAS_CONFIG.ground, area.color, fillOpacity / 100),
        profile: mapGroundProfileOf(decor),
        points: seedPoints,
        seed: seeding?.seed ?? 0,
        // Рваную кромку получает любая земля поверхности с соседом, не
        // только поле: иначе чудолесье и гарь обрываются сглаженным контуром.
        masked: edge !== null,
        bounds: {
          minX: entry.geometry.minX,
          minY: entry.geometry.minY,
          maxX: entry.geometry.maxX,
          maxY: entry.geometry.maxY,
        },
      };
      item.seam = edge !== null && (decor?.set !== undefined || decor?.seeding !== undefined);
    }

    if (item.ground !== null || item.drawing !== null) items.push(item);
  }
  if (items.length === 0 && seedings.length === 0) return [];

  const decor = resizeLayer(decorCanvas, width, height, dpr);
  decorCanvas = decor;
  const target = decor.getContext('2d');
  if (!target) return [];

  target.setTransform(dpr, 0, 0, dpr, 0, 0);
  target.clearRect(0, 0, width, height);
  target.save();
  target.translate(view().offsetX, view().offsetY);
  target.scale(view().scale, view().scale);
  // Маски обрезки живут один кадр: подложка и борозды поля делят одну.
  mapSurfaceMaskPainter.clearMasks();

  // Сначала земля всех областей, затем борозды и клочья кромки и только потом
  // символы: `clearRect` следующей области не должен затирать чужую кромку, а
  // борозда не должна полупрозрачной линией ложиться поверх клочка.
  const groundOptionsOf = (ground: NonNullable<(typeof items)[number]['ground']>) => ({
    ...ground,
    sizeOf,
    pixelScale,
    revision: props.revision,
    visible,
  });
  const feather = terrainFeatherPixels(view().scale || 1, dpr);
  for (const item of items) {
    if (item.ground === null) continue;
    const ground = item.ground;
    const options = groundOptionsOf(ground);
    if (!ground.masked) {
      mapGroundPainter.paint(target, options);

      continue;
    }
    // Маска уже режет заливку поля; подложка и борозды должны гаснуть там же.
    // Чужой грунт стирается на сцене по той же альфе: по ровному контуру
    // оставалась бы пустая полоса и читалась дугой-разграничителем.
    mapSurfaceMaskPainter.paintClipped(
      target,
      { path: ground.path, feather, bounds: ground.bounds, cacheKey: `field:${ground.areaId}`, erase: true },
      (layer) => mapGroundPainter.paint(layer, options),
    );
  }
  for (const item of items) {
    if (item.drawing === null) continue;
    const drawing = item.drawing;
    const field = drawing.area.decor?.set === 'field';
    const draw = (layer: CanvasRenderingContext2D) => {
      mapDecorPainter.paint(layer, {
        points: drawing.points,
        color: drawing.area.color,
        angle: drawing.angle,
        clip: field ? drawing.path : undefined,
        polygon: field ? drawing.polygon : undefined,
        rowStep: field ? furrowStep(drawing.area.decor?.density) : undefined,
        minSize: 3 / view().scale,
      });
    };
    if (!field) {
      draw(target);

      continue;
    }
    // Борозды поля режутся тем же контуром, что и заливка: в траве и на
    // островках их быть не должно.
    mapSurfaceMaskPainter.paintClipped(
      target,
      { path: drawing.path, feather, bounds: drawing.bounds, cacheKey: `field:${drawing.area.id}` },
      draw,
    );
  }
  for (const item of items) {
    if (item.ground !== null && item.seam) mapGroundPainter.paintSeam(target, groundOptionsOf(item.ground));
  }

  // Засев ложится поверх травяной текстуры, но под объекты и штампы.
  const passes: MapSeedPass[] = [];
  if (seedings.length > 0) {
    const spriteOf = (code: string, onLoad: () => void) => {
      const asset = sprites.get(code);
      if (!asset) return null;
      const image = mapSymbolPainter.image(asset.publicId, onLoad);

      return image === null ? null : { publicId: asset.publicId, image, meta: asset.meta };
    };
    for (const { points, shadow } of seedings) {
      passes.push(
        mapSeedingPainter.prepare({
          points,
          spriteOf,
          onImageLoad: invalidateStatic,
          visible,
          pixelScale,
          shadow: shadow ?? MAP_SEEDING_DEFAULTS.shadow,
        }),
      );
    }
  }

  target.restore();
  if (layer === 'surface') {
    // Ленты рисуются поверх земли; из слоя убираем их русла, чтобы фактура
    // грунта не просвечивала сквозь полупрозрачную заливку.
    eraseRibbons(target, blockers);
    eraseDecorMask(target, blockers);
  }

  context.save();
  context.setTransform(1, 0, 0, 1, 0, 0);
  context.drawImage(decor, 0, 0);
  context.restore();

  // Тени и кроны — отдельным проходом поверх лент: лес свисает над руслом и
  // дорогой, а не обрезается их краем. Дом не режет мягкую тень по контуру.
  return passes;
}

/** Штамп в общем проходе по глубине. */
interface SymbolDepthItem {
  y: number;
  sortOrder: number;
  symbol: MapSymbol;
}

/** Дерево в общем проходе: ключ глубины может сдвинуться подножием горы. */
interface TreeDepthItem {
  y: number;
  sortOrder: number;
  tree: MapSeedTree;
  /** Тень ещё не нарисована: дерево в переднем плане горы. */
  shadow?: boolean;
}

/** Общий проход: крона дерева или штамп поселения. */
type DepthItem = TreeDepthItem | SymbolDepthItem;

/**
 * Тени всех засевов одним проходом.
 *
 * Контекст уже в мировых координатах сцены: вид применён в `paintScene`.
 * Повторный translate/scale здесь давал бы второй масштаб, и лес уезжал бы
 * при каждом изменении зума.
 *
 * @param context Контекст в мировых координатах.
 * @param passes Засевы кадра.
 * @param skipFront Дерево в переднем плане горы: его тень ляжет поверх скалы.
 */
function drawTreeShadows(
  context: CanvasRenderingContext2D,
  passes: MapSeedPass[],
  skipFront: (x: number, y: number) => boolean,
): void {
  for (const pass of passes) pass.shadows(context, skipFront);
}

/** Горы кадра: подножие, альфа и обе зоны деревьев. */
function measureMountains(symbols: MapSymbol[], skipId: number | null): MapMountainDepth[] {
  const mountains: MapMountainDepth[] = [];
  for (const symbol of symbols) {
    if (symbol.id === skipId || symbol.assetMeta.kind !== 'mountain') continue;
    const profile = mapSymbolPainter.mountainDepth(symbol, () => invalidateStatic());
    if (profile !== null) mountains.push(profile);
  }

  return mountains;
}

/**
 * Кроны и штампы одним порядком по Y.
 *
 * Основание ствола и основание штампа — одна ось глубины: дерево ниже города
 * ложится на его стену, дерево выше — остаётся за ней. При равном Y штамп
 * рисуется первым, чтобы крона у самого основания не пропала под спрайтом.
 */
function drawDepthPasses(
  context: CanvasRenderingContext2D,
  passes: MapSeedPass[],
  symbols: MapSymbol[],
  skipId: number | null,
  mountains: MapMountainDepth[],
): void {
  const depthOf = (x: number, y: number): number => mapSymbolPainter.depthOf(mountains, x, y);

  const items: DepthItem[] = [];
  for (const pass of passes) {
    for (const tree of pass.items()) {
      // Основание горы — зона без деревьев: крона не должна просвечивать сквозь
      // скалу.
      if (mapSymbolPainter.hiddenAt(mountains, tree.x, tree.y)) continue;
      // Передний план: дерево накроет гору, а его тень надо нарисовать уже
      // после неё — иначе она останется под скалой.
      const over = mapSymbolPainter.frontAt(mountains, tree.x, tree.y);
      items.push({ y: depthOf(tree.x, tree.y), sortOrder: 0, tree, shadow: over });
    }
  }
  for (const symbol of symbols) {
    if (symbol.id === skipId) continue;
    items.push({
      y: symbol.assetMeta.kind === 'mountain' ? symbol.y : depthOf(symbol.x, symbol.y),
      sortOrder: symbol.sortOrder,
      symbol,
    });
  }
  items.sort((left, right) => {
    const depth = left.y - right.y;
    if (depth !== 0) return depth;
    if ('symbol' in left && 'symbol' in right) return left.sortOrder - right.sortOrder;
    if ('symbol' in left) return -1;
    if ('symbol' in right) return 1;

    return 0;
  });
  for (const item of items) {
    if ('symbol' in item) {
      mapSymbolPainter.paintOne(context, item.symbol, () => invalidateStatic(), view().scale);
    } else {
      if (item.shadow === true) item.tree.shadow(context);
      item.tree.paint(context);
    }
  }
}

/** Полигон, под которым декор не сажается: русло, дорога или объект. */
interface DecorBlocker {
  polygon: MapPoint[];
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
  /** Откуда блокер: засев может не учитывать ленты, но объекты учитывает. */
  kind: 'line' | 'object' | 'settlement';
  /** Объект рисуется поверх декора и полупрозрачен — его полигон надо вырезать. */
  erase: boolean;
  /** Только вырезает деревья: готовый декор под штампом не стирается. */
  seedOnly?: boolean;
  /** Готовый путь объекта: маска стирания собирается одним fill. */
  path2d?: Path2D;
  /** Исходная кромка ленты: расширенный блокер не должен стирать лишний грунт. */
  erasePolygon?: MapPoint[];
}

/** Русла, дороги и объекты: под ними деревья не растут. */
function decorBlockers(objectEntries: RenderEntry[]): DecorBlocker[] {
  const blockers: DecorBlocker[] = [];
  for (const line of sortedLines()) {
    if (line.id === liveLineId()) continue;
    // Декор вырезается по живой кромке заливки: иначе трава выглядывает на
    // расширениях и на поворотах, где митра шире полосы. Для деревьев блокер
    // шире: ствол не должен стоять на затухании дороги или у кромки воды.
    const layout = mapRibbonService.layout(line);
    const maxHalfWidth = Math.max(1, ...layout.flat.widths) / 2;
    const maxScale = Math.max(1, ...layout.organic.left, ...layout.organic.right);
    // Ствол не должен стоять на видимом затухании дороги: к кромке добавляем
    // долю полуширины и фиксированный след основания.
    const clearance = Math.max(MAP_SEEDING_LINE_CLEARANCE, maxHalfWidth * MAP_SEEDING_LINE_CLEARANCE_RATIO * maxScale);
    const band = mapRibbonService.ribbonBand(layout.flat, -1, 1, layout.organic, clearance);
    const eraseBand = [...layout.organic.edges.left, ...[...layout.organic.edges.right].reverse()];
    if (band.length >= 3 && eraseBand.length >= 3) {
      blockers.push(makeBlocker(band, false, false, 'line', eraseBand));
    }
  }
  for (const entry of objectEntries) blockers.push(entry.blocker);
  blockers.push(...settlementBlockers());

  return blockers;
}

/**
 * Пятна, под которыми не сажается лес: контур штампа или его эллипс.
 *
 * У города есть непроходимый контур — берём его. У городков и сёл контура нет,
 * поэтому клиренс повторяет силуэт спрайта: эллипс с центром в его массе.
 * Штампы не стирают готовый декор — только не дают деревьям стоять внутри.
 */
function settlementBlockers(): DecorBlocker[] {
  const map = rawMap();
  if (!map) return [];

  const blockers: DecorBlocker[] = [];
  for (const symbol of map.symbols ?? []) {
    if (symbol.assetMeta.kind !== 'settlement') continue;
    const footprint = (symbol.footprint ?? []).map((point) => symbolLocalToWorld(symbol, point));
    if (footprint.length >= 3) {
      blockers.push(makeBlocker(footprint, false, true, 'settlement'));
      continue;
    }
    const size = mapSymbolSizeOf(symbol.assetMeta) * (symbol.scale / 100);
    if (size <= 0) continue;
    // Клиренс больше силуэта на крону: иначе дерево из-под основания
    // накрывает половину знака, и посёлок в лесу читается как куча крон.
    const centerY = symbol.y - size * 0.15;
    const radiusX = size * 0.9;
    const radiusY = size * 0.95;
    const points: MapPoint[] = [];
    const steps = 16;
    for (let index = 0; index < steps; index += 1) {
      const angle = (index / steps) * Math.PI * 2;
      points.push([symbol.x + Math.cos(angle) * radiusX, centerY + Math.sin(angle) * radiusY]);
    }
    blockers.push(makeBlocker(points, false, true, 'settlement'));
  }

  return blockers;
}

function makeBlocker(
  polygon: MapPoint[],
  erase: boolean,
  seedOnly = false,
  kind: DecorBlocker['kind'] = 'object',
  erasePolygon?: MapPoint[],
): DecorBlocker {
  let minX = Number.POSITIVE_INFINITY;
  let minY = Number.POSITIVE_INFINITY;
  let maxX = Number.NEGATIVE_INFINITY;
  let maxY = Number.NEGATIVE_INFINITY;
  for (const [x, y] of polygon) {
    minX = Math.min(minX, x);
    minY = Math.min(minY, y);
    maxX = Math.max(maxX, x);
    maxY = Math.max(maxY, y);
  }

  return { polygon, minX, minY, maxX, maxY, kind, erase, seedOnly, erasePolygon };
}

/** Точка внутри блокера; сначала дешёвая проверка по прямоугольнику. */
function insideBlocker(x: number, y: number, blocker: DecorBlocker): boolean {
  if (x < blocker.minX || x > blocker.maxX || y < blocker.minY || y > blocker.maxY) return false;

  return mapGeometryService.pointInPolygon([x, y], blocker.polygon);
}

/** Стирает из готового декора объекты: они выше и полупрозрачны. */
function eraseDecorMask(context: CanvasRenderingContext2D, blockers: DecorBlocker[]): void {
  eraseBlockers(
    context,
    blockers.filter((blocker) => blocker.erase),
  );
}

/** Стирает грунт с лент: русло и дорога остаются в своих цветах. */
function eraseRibbons(context: CanvasRenderingContext2D, blockers: DecorBlocker[]): void {
  eraseBlockers(
    context,
    blockers.filter((blocker) => !blocker.erase && !blocker.seedOnly),
  );
}

function eraseBlockers(context: CanvasRenderingContext2D, mask: DecorBlocker[]): void {
  if (mask.length === 0) return;

  context.save();
  context.translate(view().offsetX, view().offsetY);
  context.scale(view().scale, view().scale);
  context.globalCompositeOperation = 'destination-out';
  context.fillStyle = '#000';
  const maskPath = new Path2D();
  for (const blocker of mask) {
    if (blocker.path2d) maskPath.addPath(blocker.path2d);
    else tracePath(maskPath, blocker.erasePolygon ?? blocker.polygon);
  }
  context.fill(maskPath);
  context.restore();
}

/** Заливка и берега лент — часть статичного слоя. */
function drawLineBodies(context: CanvasRenderingContext2D): void {
  const map = rawMap();
  if (!map || !rawVariant()) return;
  mapLinePainter.paint(context, {
    lines: sortedLines(),
    mapOpacity: map.fillOpacity,
    scale: view().scale,
    // Объект под перетаскиванием живёт в динамическом слое: статичный слой
    // собран без него, иначе на карте остался бы старый след.
    skipId: liveLineId(),
  });
}

/** Лента под перетаскиванием: пересобирается каждый кадр, но она одна. */
function drawLiveLine(context: CanvasRenderingContext2D): void {
  const id = liveLineId();
  const map = rawMap();
  if (id === null || map === null) return;
  const line = map.lines.find((candidate) => candidate.id === id && candidate.isPresent);
  if (!line) return;
  mapLinePainter.paintOne(context, line, { mapOpacity: map.fillOpacity, scale: view().scale });
}

/** Область под перетаскиванием: путь меняется каждый кадр, но она одна. */
function drawLiveArea(context: CanvasRenderingContext2D): void {
  const id = liveAreaId();
  const map = rawMap();
  if (id === null || map === null) return;
  const area = ensureAreaIndex().get(id);
  if (!area) return;
  const entry = geometryEntryOf(area);
  if (!entry) return;
  const scale = props.viewport.scale || 1;
  context.save();
  context.globalAlpha = mapRenderService.areaFillOpacity(area, map.fillOpacity) / 100;
  context.fillStyle = area.color;
  context.fill(entry.path2d);
  context.globalAlpha = 1;
  if (area.stroke) {
    context.strokeStyle = area.stroke;
    context.lineWidth = (area.strokeWidth || MAP_AREA_STROKE.defaultWidth) / scale;
    context.stroke(entry.path2d);
  }
  context.restore();
}

/** Рябь: единственная часть лент, которая перерисовывается каждый кадр. */
function drawFlow(context: CanvasRenderingContext2D): void {
  if (!rawMap() || !rawVariant()) return;
  for (const line of sortedLines()) {
    if (line.decor?.flow?.enabled !== true) continue;
    drawLineFlow(context, line, mapRibbonService.layout(line));
  }
}

/** Подсветка выбранного элемента поверх статичного слоя. */
function drawSelection(context: CanvasRenderingContext2D): void {
  if (!props.editing) return;
  const scale = props.viewport.scale || 1;
  if (props.selectedIds.length > 0) {
    const batch = new Path2D();
    let count = 0;
    for (const id of props.selectedIds) {
      const area = ensureAreaIndex().get(id);
      if (!area) continue;
      const entry = geometryEntryOf(area);
      if (!entry) continue;
      batch.addPath(entry.path2d);
      count += 1;
    }
    if (count > 0) {
      context.save();
      context.strokeStyle = '#1e88e5';
      context.lineWidth = (MAP_CANVAS_CONFIG.areaStrokeWidth + 1) / scale;
      context.stroke(batch);
      context.restore();
    }
  }

  const selected = props.selected;
  if (!selected) return;

  if (selected.kind === 'area') {
    const path = flatShapeOf(selected.id);
    if (!path || path.length < 3) return;
    context.beginPath();
    path.forEach((point, index) => {
      if (index === 0) {
        context.moveTo(point[0], point[1]);
      } else {
        context.lineTo(point[0], point[1]);
      }
    });
    context.closePath();
    context.strokeStyle = '#1e88e5';
    context.lineWidth = (MAP_CANVAS_CONFIG.areaStrokeWidth + 2) / props.viewport.scale;
    context.stroke();

    return;
  }

  if (selected.kind === 'line') {
    const line = sortedLines().find((candidate) => candidate.id === selected.id);
    if (!line) return;
    drawPolyline(context, mapRibbonService.layout(line).flat.points, '#1e88e5', 2 / props.viewport.scale);
  }
}

/** Обводка выбранного штампа и его контуров. */
function drawSymbolSelection(context: CanvasRenderingContext2D): void {
  if (!props.editing) return;
  const id = props.selectedSymbolId;
  if (id === null) return;
  const symbol = rawMap()?.symbols.find((candidate) => candidate.id === id);
  if (!symbol) return;
  const lineWidth = 2 / (props.viewport.scale || 1);
  mapSymbolPainter.paintSelection(context, symbol, lineWidth);
  // Ссылочный контур других зон при правке не рисуем: его пунктир сливается
  // с черновиком и мешает видеть, что тянешь.
  if (!props.footprintEditing) {
    mapSymbolPainter.paintFootprint(context, symbol, lineWidth, 'base');
    mapSymbolPainter.paintFootprint(context, symbol, lineWidth, 'front');
  }
}

/** Черновик контура штампа: гладкая кривая, вершины и ручки. */
function drawFootprintDraft(context: CanvasRenderingContext2D): void {
  if (!props.editing || !props.footprintEditing) return;
  const points = props.footprintPreview;
  if (points.length === 0) return;
  const scale = props.viewport.scale || 1;
  const color = MAP_SYMBOL_ZONE_COLORS[props.footprintZone];
  const lineWidth = 2 / scale;
  context.save();
  context.beginPath();
  points.forEach(([x, y], index) => {
    if (index === 0) context.moveTo(x, y);
    else context.lineTo(x, y);
  });
  if (points.length >= 3) context.closePath();
  // Пунктир без сплошной подложки: сквозь промежутки видно кромку спрайта.
  context.setLineDash([7 * lineWidth, 4 * lineWidth]);
  context.lineWidth = lineWidth;
  context.strokeStyle = color.stroke;
  context.stroke();
  context.setLineDash([]);

  // Ручки: сохранённые видны приглушённо, у активной вершины — направляющие-
  // заглушки. Тянуть можно любую: заглушка сразу становится ручкой.
  const active = props.footprintActive;
  const stub = MAP_CANVAS_CONFIG.handleStub / scale;
  const anchors = props.footprintAnchors;
  for (let index = 0; index < props.footprintHandles.length; index += 1) {
    const handle = props.footprintHandles[index];
    const point = handle.point;
    const hasIn = Math.hypot(handle.in[0] - point[0], handle.in[1] - point[1]) > 1e-6;
    const hasOut = Math.hypot(handle.out[0] - point[0], handle.out[1] - point[1]) > 1e-6;
    if (hasIn) drawDraftHandle(context, point, handle.in, color.stroke, 1 / scale, 3 / scale, index === active);
    if (hasOut) drawDraftHandle(context, point, handle.out, color.stroke, 1 / scale, 3 / scale, index === active);
    if (index !== active || anchors.length < 3) continue;
    const previous = anchors[(index - 1 + anchors.length) % anchors.length];
    const next = anchors[(index + 1) % anchors.length];
    const dx = next[0] - previous[0];
    const dy = next[1] - previous[1];
    const length = Math.hypot(dx, dy);
    if (length < 1e-6) continue;
    const inPoint: MapPoint = [point[0] - (dx / length) * stub, point[1] - (dy / length) * stub];
    const outPoint: MapPoint = [point[0] + (dx / length) * stub, point[1] + (dy / length) * stub];
    if (!hasIn) drawDraftHandle(context, point, inPoint, color.stroke, 1 / scale, 3 / scale, true, true);
    if (!hasOut) drawDraftHandle(context, point, outPoint, color.stroke, 1 / scale, 3 / scale, true, true);
  }

  props.footprintAnchors.forEach(([x, y], index) => {
    const isActive = index === active;
    const radius = (isActive ? 5 : 4) / scale;
    // Тёмный ореол: белая точка читается и на светлой траве, и на грунте.
    context.beginPath();
    context.arc(x, y, radius + 1.5 / scale, 0, Math.PI * 2);
    context.fillStyle = 'rgba(0, 0, 0, 0.55)';
    context.fill();
    context.beginPath();
    context.arc(x, y, radius, 0, Math.PI * 2);
    context.fillStyle = isActive ? color.stroke : '#ffffff';
    context.fill();
    context.lineWidth = 1.5 / scale;
    context.strokeStyle = isActive ? '#ffffff' : color.stroke;
    context.stroke();
  });
  context.restore();
}

/** Поводок ручки черновика в мировых координатах. */
function drawDraftHandle(
  context: CanvasRenderingContext2D,
  base: MapPoint,
  target: MapPoint,
  color: string,
  lineWidth: number,
  radius: number,
  active: boolean,
  stub = false,
): void {
  context.beginPath();
  context.moveTo(base[0], base[1]);
  context.lineTo(target[0], target[1]);
  context.lineWidth = lineWidth;
  context.strokeStyle = color;
  context.globalAlpha = active ? 0.95 : 0.55;
  context.setLineDash(stub ? [2 * lineWidth * 2, 3 * lineWidth * 2] : [4 * lineWidth * 2, 3 * lineWidth * 2]);
  context.stroke();
  context.setLineDash([]);
  context.beginPath();
  context.arc(target[0], target[1], radius + 1.5 * lineWidth, 0, Math.PI * 2);
  context.fillStyle = 'rgba(0, 0, 0, 0.55)';
  context.globalAlpha = 1;
  context.fill();
  context.beginPath();
  context.arc(target[0], target[1], radius, 0, Math.PI * 2);
  context.fillStyle = active ? color : '#ffffff';
  context.globalAlpha = active ? 1 : 0.9;
  context.fill();
  context.lineWidth = lineWidth;
  context.strokeStyle = active ? '#ffffff' : color;
  context.stroke();
  context.globalAlpha = 1;
}

/** Штамп под перетаскиванием: статичный слой его пропускает. */
function drawLiveSymbol(context: CanvasRenderingContext2D): void {
  const symbol = props.liveSymbol;
  if (symbol === null) return;
  if (symbol.trampled === true) {
    const polygon = mapTrampledPainter.contourOf(symbol);
    if (polygon.length >= 3) {
      mapTrampledPainter.paint(context, symbol, polygon, Math.max(1, Math.min(4, view().scale)));
    }
  }
  mapSymbolPainter.paintOne(context, symbol, () => scheduleDraw(), view().scale);
}

/** Подсветка наведения в просмотре: силуэт штампа поверх статичной сцены. */
function drawHoverOverlay(context: CanvasRenderingContext2D): void {
  const symbol = hoveredStamp();
  if (symbol === null) return;
  mapSymbolPainter.paintHover(context, symbol, () => scheduleDraw());
}

/** Рамка массового выделения. */
function drawMarquee(context: CanvasRenderingContext2D): void {
  if (!props.editing) return;
  const marquee = props.marquee;
  if (!marquee) return;
  const scale = props.viewport.scale || 1;
  const minX = Math.min(marquee.start[0], marquee.end[0]);
  const minY = Math.min(marquee.start[1], marquee.end[1]);
  const width = Math.abs(marquee.end[0] - marquee.start[0]);
  const height = Math.abs(marquee.end[1] - marquee.start[1]);
  context.save();
  context.fillStyle = 'rgba(30, 136, 229, 0.12)';
  context.fillRect(minX, minY, width, height);
  context.strokeStyle = '#1e88e5';
  context.lineWidth = 1 / scale;
  context.setLineDash([4 / scale, 3 / scale]);
  context.strokeRect(minX, minY, width, height);
  context.restore();
}

/** Контур ленты: левый край вперёд, правый назад. */
function traceRibbonRange(context: CanvasRenderingContext2D, edges: RibbonEdges, from: number, to: number): void {
  const left = sliceEdge(edges.left, from, to);
  const right = sliceEdge(edges.right, from, to);
  context.beginPath();
  left.forEach((point, index) => {
    if (index === 0) {
      context.moveTo(point[0], point[1]);
    } else {
      context.lineTo(point[0], point[1]);
    }
  });
  for (let index = right.length - 1; index >= 0; index -= 1) {
    context.lineTo(right[index][0], right[index][1]);
  }
  context.closePath();
}

/** Кусок края между дробными индексами сэмплов. */
function sliceEdge(edge: MapPoint[], from: number, to: number): MapPoint[] {
  const points: MapPoint[] = [mapRibbonService.edgePoint(edge, from)];
  const start = Math.floor(from);
  const end = Math.ceil(to);
  for (let index = start + 1; index < end; index += 1) {
    if (index > from && index < to) points.push(edge[index]);
  }
  const last = mapRibbonService.edgePoint(edge, to);
  const previous = points[points.length - 1];
  if (Math.hypot(last[0] - previous[0], last[1] - previous[1]) > 1e-6) {
    points.push(last);
  }

  return points;
}

/** Рябь внутри клипа ленты: мягкие линзы, которые едут и мерцают. */
function drawLineFlow(context: CanvasRenderingContext2D, line: MapLine, layout: RibbonLayout): void {
  const flow = line.decor?.flow;
  if (!flow?.enabled || layout.flat.points.length < 2) return;
  const particles = mapRibbonService.flowParticles(line, layout);
  if (particles.length === 0) return;
  const glints = mapRibbonService.flowGlints(
    particles,
    layout.flat,
    drawTime,
    flow.speed,
    flow.direction,
    reducedMotion,
  );
  if (glints.length === 0) return;

  context.save();
  traceRibbonRange(context, layout.organic.edges, 0, layout.flat.points.length - 1);
  context.clip();
  for (const glint of glints) {
    context.fillStyle = glint.color;
    context.globalAlpha = glint.alpha * 0.4;
    tracePolygon(context, glint.halo);
    context.fill();
    context.globalAlpha = glint.alpha * 0.7;
    tracePolygon(context, glint.points);
    context.fill();
  }
  context.restore();
  context.globalAlpha = 1;
}

/** Замыкает полигон по точкам. */
function tracePolygon(context: CanvasRenderingContext2D, points: MapPoint[]): void {
  if (points.length < 3) return;
  context.beginPath();
  points.forEach((point, index) => {
    if (index === 0) {
      context.moveTo(point[0], point[1]);
    } else {
      context.lineTo(point[0], point[1]);
    }
  });
  context.closePath();
}

function drawPolyline(context: CanvasRenderingContext2D, points: MapPoint[], color: string, width: number): void {
  if (points.length < 2) return;
  context.beginPath();
  points.forEach((point, index) => {
    if (index === 0) {
      context.moveTo(point[0], point[1]);
    } else {
      context.lineTo(point[0], point[1]);
    }
  });
  context.strokeStyle = color;
  context.lineWidth = width;
  context.lineCap = 'round';
  context.lineJoin = 'round';
  context.stroke();
}

function drawRoute(context: CanvasRenderingContext2D): void {
  if (!props.route || props.route.points.length < 2) return;
  const simplified = mapGeometryService.simplifyPath(props.route.points, routeTolerance(props.route.points));
  const smooth = mapGeometryService.smoothPath(simplified);
  drawPolyline(context, smooth, '#d81b60', MAP_CANVAS_CONFIG.routeWidth / view().scale);
}

/** Допуск упрощения по медианному шагу точек сетки. */
function routeTolerance(points: MapPoint[]): number {
  const steps: number[] = [];
  for (let index = 1; index < points.length; index += 1) {
    steps.push(mapGeometryService.distance(points[index - 1], points[index]));
  }
  steps.sort((left, right) => left - right);
  const median = steps[Math.floor(steps.length / 2)] ?? 2;

  return Math.max(1.5, median * 0.75);
}

function drawAreaLabels(context: CanvasRenderingContext2D): void {
  const map = rawMap();
  if (!map) return;
  context.font = '12px Roboto, sans-serif';
  context.textAlign = 'center';
  context.textBaseline = 'middle';
  context.lineWidth = 3;
  context.strokeStyle = 'rgba(255, 255, 255, 0.85)';
  context.fillStyle = '#263238';
  const rect = visibleWorldRect();
  const selectedId = props.selected?.kind === 'area' ? props.selected.id : null;
  const live = liveAreaId();
  const scale = props.viewport.scale || 1;
  for (const area of map.areas) {
    if (area.id === live) continue;
    // Подпись места живёт вместе с иконкой в drawPlaces: здесь только области.
    if (area.nodeId !== null) continue;
    const label = area.label.trim();
    if (label === '') continue;
    const geometry = geometryOf(area);
    if (!geometry || !intersects(geometry, rect, 0)) continue;
    // Место и выделение подписаны всегда; остальные — когда область на экране
    // достаточно крупная, иначе тысячи подписей превращают карту в кашу.
    if (!props.showLabels && area.nodeId === null && area.id !== selectedId) {
      const extent = Math.max(geometry.maxX - geometry.minX, geometry.maxY - geometry.minY) * scale;
      if (extent < MAP_CANVAS_CONFIG.labelMinSize) continue;
    }
    const point = toScreen(mapGeometryService.polygonCentroid(geometry.path));
    context.strokeText(label, point.x, point.y);
    context.fillText(label, point.x, point.y);
  }
  context.textAlign = 'start';
}

/**
 * Резервирует прямоугольник под подпись.
 *
 * Подписи соседних поселений на обзоре наезжают друг на друга; первая занявшая
 * место остаётся, пересекающаяся пропускается.
 */
function reserveLabel(box: { x: number; y: number; width: number; height: number }): boolean {
  for (const other of labelBoxes) {
    if (
      box.x < other.x + other.width &&
      box.x + box.width > other.x &&
      box.y < other.y + other.height &&
      box.y + box.height > other.y
    ) {
      return false;
    }
  }
  labelBoxes.push(box);

  return true;
}

function drawNodes(context: CanvasRenderingContext2D): void {
  const map = rawMap();
  const variant = rawVariant();
  if (!map || !variant) return;
  const points = placements();
  const linked = areaNodeIds();
  for (const node of map.nodes) {
    const point = points[node.id];
    if (!point) continue;
    if (linked.has(node.id)) continue;
    const screen = toScreen(point);
    const isSelected = props.editing && props.selected?.kind === 'node' && props.selected.id === node.id;
    const hasLink = node.linkedMap !== null;
    const placement = node.placements.find((candidate) => candidate.variantId === variant.id && candidate.isPresent);
    const label = placement?.labelOverride || node.name;
    const linkedSymbol = settlementOfNode(node.id);
    const settlement =
      linkedSymbol === null
        ? settlementAt(point)
        : {
            symbol: linkedSymbol,
            width: mapSymbolSizeOf(linkedSymbol.assetMeta) * (linkedSymbol.scale / 100),
          };
    // Штамп уже изображает поселение: иконку не рисуем, подпись ставим от
    // основания штампа, а не от точки узла — вручную штамп может быть сдвинут.
    if (settlement) {
      const anchor = toScreen([settlement.symbol.x, settlement.symbol.y]);
      const width = settlement.width * (props.viewport.scale || 1);
      if (label) drawPlaceLabel(context, anchor, width, label, 12, hasLink);

      continue;
    }
    const glyph = mapNodeIconService.getGlyph(node.icon);
    // В просмотре маркер узла — техничка: остаётся только значок места,
    // если он задан картой.
    if (glyph) {
      drawNodeIcon(context, screen, glyph, isSelected, !props.viewMode && hasLink);
    } else if (!props.viewMode) {
      drawNodeDot(context, screen, isSelected, hasLink);
    }
    if (node.id === hoveredNodeId.value) {
      drawNodeHover(
        context,
        screen,
        glyph === null ? MAP_CANVAS_CONFIG.nodeRadius * 2.4 : MAP_CANVAS_CONFIG.nodeIconSize * 0.75,
      );
    }
    if (label) {
      const offset = glyph ? MAP_CANVAS_CONFIG.nodeIconSize / 2 + 3 : MAP_CANVAS_CONFIG.nodeRadius + 4;
      context.font = '12px Roboto, sans-serif';
      context.textAlign = 'start';
      const width = context.measureText(label).width;
      if (reserveLabel({ x: screen.x + offset, y: screen.y - 7, width, height: 14 })) {
        context.fillStyle = '#263238';
        context.textBaseline = 'middle';
        context.fillText(label, screen.x + offset, screen.y);
      }
    }
  }
}

/**
 * Места: пятно уже нарисовано в статичном слое, здесь знак типа и подпись.
 *
 * Знак экранный: на карте региона город — условный знак, а не план застройки.
 * Пятно задаёт только уровень детализации: точка → силуэт → полный знак.
 */
function drawPlaces(context: CanvasRenderingContext2D, dpr: number): void {
  const entries = placeEntries();
  if (entries.length === 0) return;
  const width = lastSize.width;
  const height = lastSize.height;
  const scale = props.viewport.scale || 1;
  context.save();
  context.textAlign = 'center';
  context.textBaseline = 'middle';
  for (const { area, node, geometry } of entries) {
    const centroid = mapGeometryService.polygonCentroid(geometry.path);
    const center = toScreen(centroid);
    if (center.x < -160 || center.y < -160 || center.x > width + 160 || center.y > height + 160) continue;
    const worldExtent = Math.max(geometry.maxX - geometry.minX, geometry.maxY - geometry.minY);
    const kind = placeKindOfIcon(node.icon);
    const info = MAP_PLACE_SYMBOL[kind];
    const linkedSymbol = settlementOfNode(node.id);
    const settlement =
      linkedSymbol === null
        ? settlementAt(centroid)
        : {
            symbol: linkedSymbol,
            width: mapSymbolSizeOf(linkedSymbol.assetMeta) * (linkedSymbol.scale / 100),
          };
    const symbolWidth = settlement === null ? placeSymbolWidth(kind, worldExtent * scale) : settlement.width * scale;
    const linked = node.linkedMap !== null;
    const label = (node.name || area.label).trim();
    const labelCenter = settlement === null ? center : toScreen([settlement.symbol.x, settlement.symbol.y]);
    // На регионе штамп заменяет процедурный знак; без штампа знак остаётся.
    if (settlement === null) {
      if (placeLodOf(worldExtent * scale) === 'dot') {
        drawPlaceDot(context, center);
      } else {
        mapPlaceSymbolPainter.paint(context, center, {
          kind,
          seed: area.id,
          width: symbolWidth,
          dpr,
          lod: placeLodOf(worldExtent * scale) === 'silhouette' ? 'silhouette' : 'full',
        });
        if (props.editing && props.selected?.kind === 'area' && props.selected.id === area.id) {
          drawPlaceSelection(context, center, symbolWidth);
        }
      }
    }
    if (settlement === null && node.id === hoveredNodeId.value) drawAreaHover(context, geometry.path);
    if (label !== '') {
      drawPlaceLabel(context, labelCenter, symbolWidth, label, info.labelSize, linked);
    }
  }
  context.restore();
  context.textAlign = 'start';
}

/** Точка вместо знака: на обзорном масштабе знак превратился бы в кашу. */
function drawPlaceDot(context: CanvasRenderingContext2D, point: CanvasPoint): void {
  context.beginPath();
  context.arc(point.x, point.y, 4.5, 0, Math.PI * 2);
  context.fillStyle = '#e7ddc9';
  context.fill();
  context.lineWidth = 1.5;
  context.strokeStyle = '#5a5045';
  context.stroke();
}

/** Подпись под знаком: та же краска, что у остальных мест, но крупнее. */
function drawPlaceLabel(
  context: CanvasRenderingContext2D,
  center: CanvasPoint,
  symbolWidth: number,
  label: string,
  size: number,
  linked: boolean,
): void {
  // Подпись справа от знака, как у точечных мест: снизу она наезжала на
  // подписи соседних областей.
  const x = center.x + symbolWidth * 0.5 + 4;
  const y = center.y + symbolWidth * 0.04;
  context.textAlign = 'start';
  context.textBaseline = 'middle';
  context.font = `600 ${size}px Roboto, sans-serif`;
  const width = context.measureText(label).width;
  if (!reserveLabel({ x, y: y - size * 0.6, width, height: size * 1.2 })) return;
  context.lineWidth = 2.5;
  context.strokeStyle = 'rgba(255, 255, 255, 0.88)';
  context.fillStyle = '#263238';
  context.strokeText(label, x, y);
  context.fillText(label, x, y);
  if (!linked) return;
  // Ссылка на карту города — пунктир под подписью, а не кольцо поверх знака.
  context.save();
  context.setLineDash([2, 2]);
  context.lineWidth = 1;
  context.strokeStyle = 'rgba(69, 90, 100, 0.55)';
  context.beginPath();
  context.moveTo(x, y + size * 0.72);
  context.lineTo(x + width, y + size * 0.72);
  context.stroke();
  context.restore();
}

/** Выделение места: пунктирный эллипс по основанию знака. */
function drawPlaceSelection(context: CanvasRenderingContext2D, center: CanvasPoint, symbolWidth: number): void {
  context.save();
  context.setLineDash([4, 3]);
  context.lineWidth = 1.5;
  context.strokeStyle = '#1e88e5';
  context.beginPath();
  context.ellipse(center.x, center.y, symbolWidth * 0.46, symbolWidth * 0.24, 0, 0, Math.PI * 2);
  context.stroke();
  context.restore();
}

/**
 * Наведение на площадное место: подсвечивается его собственная форма.
 *
 * Контур берётся из уже посчитанной геометрии, поэтому подсветка совпадает с
 * пятном на карте даже у сложных озёр и городских границ.
 */
function drawAreaHover(context: CanvasRenderingContext2D, path: MapPoint[]): void {
  if (path.length < 3) return;
  context.save();
  context.beginPath();
  path.forEach((point, index) => {
    const screen = toScreen(point);
    if (index === 0) context.moveTo(screen.x, screen.y);
    else context.lineTo(screen.x, screen.y);
  });
  context.closePath();
  context.fillStyle = 'rgba(255, 255, 255, 0.18)';
  context.fill();
  context.lineWidth = 1.5;
  context.strokeStyle = 'rgba(30, 136, 229, 0.62)';
  context.stroke();
  context.restore();
}

/** Наведение на точечное место: мягкий ореол вокруг знака. */
function drawNodeHover(context: CanvasRenderingContext2D, center: CanvasPoint, radius: number): void {
  context.save();
  context.beginPath();
  context.arc(center.x, center.y, radius, 0, Math.PI * 2);
  context.fillStyle = 'rgba(255, 255, 255, 0.2)';
  context.fill();
  context.lineWidth = 1.5;
  context.strokeStyle = 'rgba(30, 136, 229, 0.62)';
  context.stroke();
  context.restore();
}

/** Обычный маркер узла; ссылка на другую карту добавляет акцентное кольцо. */
function drawNodeDot(
  context: CanvasRenderingContext2D,
  point: CanvasPoint,
  isSelected: boolean,
  hasLink: boolean,
): void {
  context.beginPath();
  context.arc(point.x, point.y, MAP_CANVAS_CONFIG.nodeRadius, 0, Math.PI * 2);
  context.fillStyle = '#ffffff';
  context.fill();
  context.lineWidth = isSelected ? 3 : 2;
  context.strokeStyle = isSelected ? '#1e88e5' : '#455a64';
  context.stroke();
  if (hasLink) drawLinkRing(context, point, MAP_CANVAS_CONFIG.nodeRadius + 3.5);
}

/** Значок типа места вместо точки; halo держит его читаемым на любом фоне. */
function drawNodeIcon(
  context: CanvasRenderingContext2D,
  point: CanvasPoint,
  glyph: string,
  isSelected: boolean,
  hasLink: boolean,
): void {
  const size = MAP_CANVAS_CONFIG.nodeIconSize;
  context.save();
  context.font = `${size}px "Material Design Icons"`;
  context.textAlign = 'center';
  context.textBaseline = 'middle';
  context.lineWidth = 3;
  context.strokeStyle = '#ffffff';
  context.strokeText(glyph, point.x, point.y + 1);
  context.fillStyle = '#263238';
  context.fillText(glyph, point.x, point.y + 1);
  context.restore();
  if (hasLink) drawLinkRing(context, point, size / 2 + 1);
  if (isSelected) {
    context.beginPath();
    context.arc(point.x, point.y, size / 2 + 3, 0, Math.PI * 2);
    context.lineWidth = 2;
    context.strokeStyle = '#1e88e5';
    context.stroke();
  }
}

/** Кольцо связи: видно до клика, но не спорит с выделением. */
function drawLinkRing(context: CanvasRenderingContext2D, point: CanvasPoint, radius: number): void {
  context.beginPath();
  context.arc(point.x, point.y, radius, 0, Math.PI * 2);
  context.lineWidth = 2;
  context.strokeStyle = '#1e88e5';
  context.stroke();
}

function drawEditorHandles(context: CanvasRenderingContext2D): void {
  if (!props.editing || rawMap()?.canEdit !== true) return;
  const area = selectedArea();
  if (area) {
    const target = props.selectedTarget;
    const activeVertexIndex =
      target !== null &&
      (target.kind === 'area-vertex' || target.kind === 'area-handle-in' || target.kind === 'area-handle-out') &&
      target.id === area.id
        ? target.index
        : null;

    area.path.forEach((point, index) => {
      const handle = area.handles[index] ?? { in: [0, 0] as MapPoint, out: [0, 0] as MapPoint };
      if (index === activeVertexIndex) {
        const display = mapGeometryService.areaDisplayHandles(
          area.path,
          area.handles,
          index,
          MAP_CANVAS_CONFIG.handleStub / props.viewport.scale,
        );
        drawBezierHandle(context, point, display.in, '#8e24aa', true, display.inIsStub);
        drawBezierHandle(context, point, display.out, '#8e24aa', true, display.outIsStub);
      } else {
        if (Math.hypot(handle.in[0], handle.in[1]) > 1) {
          drawBezierHandle(context, point, [point[0] + handle.in[0], point[1] + handle.in[1]], '#b39ddb', false, false);
        }
        if (Math.hypot(handle.out[0], handle.out[1]) > 1) {
          drawBezierHandle(
            context,
            point,
            [point[0] + handle.out[0], point[1] + handle.out[1]],
            '#b39ddb',
            false,
            false,
          );
        }
      }
    });

    area.path.forEach((point, index) => {
      drawVertex(context, point, isActive('area-vertex', area.id, index));
    });
  }

  const line = selectedLine();
  if (line) {
    const target = props.selectedTarget;
    const handles = line.handles ?? [];
    const activeVertexIndex =
      target !== null &&
      (target.kind === 'line-vertex' || target.kind === 'line-handle-in' || target.kind === 'line-handle-out') &&
      target.id === line.id
        ? target.index
        : null;

    line.points.forEach((point, index) => {
      const widthPoint = mapGeometryService.widthHandlePoint(
        line.points,
        handles,
        line.widths,
        index,
        MAP_CANVAS_CONFIG.handleOffset / props.viewport.scale,
      );
      const active = target?.kind === 'line-width' && target.id === line.id && target.index === index;
      drawWidthHandle(context, point, widthPoint, active);
    });

    line.points.forEach((point, index) => {
      const handle = handles[index] ?? { in: [0, 0] as MapPoint, out: [0, 0] as MapPoint };
      if (index === activeVertexIndex) {
        const display = mapGeometryService.lineDisplayHandles(
          line.points,
          handles,
          index,
          MAP_CANVAS_CONFIG.handleStub / props.viewport.scale,
        );
        drawBezierHandle(context, point, display.in, '#8e24aa', true, display.inIsStub);
        drawBezierHandle(context, point, display.out, '#8e24aa', true, display.outIsStub);
      } else {
        if (Math.hypot(handle.in[0], handle.in[1]) > 1) {
          drawBezierHandle(context, point, [point[0] + handle.in[0], point[1] + handle.in[1]], '#b39ddb', false, false);
        }
        if (Math.hypot(handle.out[0], handle.out[1]) > 1) {
          drawBezierHandle(
            context,
            point,
            [point[0] + handle.out[0], point[1] + handle.out[1]],
            '#b39ddb',
            false,
            false,
          );
        }
      }
    });

    line.points.forEach((point, index) => {
      drawVertex(context, point, target?.kind === 'line-vertex' && target.id === line.id && target.index === index);
    });
  }
}

function isActive(kind: MapEditTarget['kind'], id: number, index: number): boolean {
  const target = props.selectedTarget;

  return target?.kind === kind && target.id === id && target.index === index;
}

function drawVertex(context: CanvasRenderingContext2D, point: MapPoint, active: boolean): void {
  const screen = toScreen(point);
  const size = active ? MAP_CANVAS_CONFIG.vertexRadius + 2 : MAP_CANVAS_CONFIG.vertexRadius;
  context.beginPath();
  context.rect(screen.x - size, screen.y - size, size * 2, size * 2);
  context.fillStyle = active ? '#1e88e5' : '#ffffff';
  context.fill();
  context.strokeStyle = '#1e88e5';
  context.lineWidth = 1.5;
  context.stroke();
}

function drawBezierHandle(
  context: CanvasRenderingContext2D,
  base: MapPoint,
  target: MapPoint,
  color: string,
  active: boolean,
  stub: boolean,
): void {
  const center = toScreen(base);
  const handle = toScreen(target);
  context.beginPath();
  context.moveTo(center.x, center.y);
  context.lineTo(handle.x, handle.y);
  context.strokeStyle = color;
  context.lineWidth = active ? 1.5 : 1;
  context.setLineDash(stub ? [2, 3] : [4, 3]);
  context.stroke();
  context.setLineDash([]);
  const radius = active ? MAP_CANVAS_CONFIG.handleRadius : MAP_CANVAS_CONFIG.handleRadius - 1;
  context.beginPath();
  if (active) {
    context.arc(handle.x, handle.y, radius + 1, 0, Math.PI * 2);
  } else {
    context.arc(handle.x, handle.y, radius, 0, Math.PI * 2);
  }
  context.fillStyle = active ? '#ffffff' : 'rgba(255, 255, 255, 0.75)';
  context.fill();
  context.strokeStyle = color;
  context.lineWidth = active ? 2 : 1.25;
  context.stroke();
}

/** Ручка ширины: ромб на краю полосы с коротким поводком от осевой линии. */
function drawWidthHandle(context: CanvasRenderingContext2D, base: MapPoint, target: MapPoint, active: boolean): void {
  const center = toScreen(base);
  const handle = toScreen(target);
  context.beginPath();
  context.moveTo(center.x, center.y);
  context.lineTo(handle.x, handle.y);
  context.strokeStyle = 'rgba(249, 168, 37, 0.65)';
  context.lineWidth = 1;
  context.stroke();
  const size = active ? MAP_CANVAS_CONFIG.handleRadius + 3 : MAP_CANVAS_CONFIG.handleRadius + 1;
  context.beginPath();
  context.moveTo(handle.x, handle.y - size);
  context.lineTo(handle.x + size, handle.y);
  context.lineTo(handle.x, handle.y + size);
  context.lineTo(handle.x - size, handle.y);
  context.closePath();
  context.fillStyle = active ? '#f57c00' : '#f9a825';
  context.fill();
  context.strokeStyle = '#5d4037';
  context.lineWidth = 1.25;
  context.stroke();
}

function drawDraft(context: CanvasRenderingContext2D): void {
  if (!props.editing) return;
  drawPolylineDraft(context, props.draftArea, true);
  drawPolylineDraft(context, props.draftLine, false);
  drawRectDraft(context);
  drawCalibration(context);
  drawRuler(context);
}

function drawPolylineDraft(context: CanvasRenderingContext2D, points: MapPoint[], isClosed: boolean): void {
  if (points.length === 0) return;
  context.beginPath();
  points.forEach((point, index) => {
    const screen = toScreen(point);
    if (index === 0) {
      context.moveTo(screen.x, screen.y);
    } else {
      context.lineTo(screen.x, screen.y);
    }
  });
  if (hoverPoint.value && points.length > 0) {
    const screen = toScreen(hoverPoint.value);
    context.lineTo(screen.x, screen.y);
  }
  if (isClosed && points.length >= 2) {
    const first = toScreen(points[0]);
    context.lineTo(first.x, first.y);
  }
  context.strokeStyle = '#1e88e5';
  context.lineWidth = 2;
  context.setLineDash([6, 4]);
  context.stroke();
  context.setLineDash([]);
  for (const point of points) {
    const screen = toScreen(point);
    context.beginPath();
    context.arc(screen.x, screen.y, 4, 0, Math.PI * 2);
    context.fillStyle = '#1e88e5';
    context.fill();
  }
}

function drawRectDraft(context: CanvasRenderingContext2D): void {
  const start = props.rectPoints[0];
  if (!start) return;
  const startScreen = toScreen(start);
  context.beginPath();
  context.arc(startScreen.x, startScreen.y, 4, 0, Math.PI * 2);
  context.fillStyle = '#1e88e5';
  context.fill();
  if (!hoverPoint.value) return;
  const endScreen = toScreen(hoverPoint.value);
  context.strokeStyle = '#1e88e5';
  context.lineWidth = 2;
  context.setLineDash([6, 4]);
  context.strokeRect(
    Math.min(startScreen.x, endScreen.x),
    Math.min(startScreen.y, endScreen.y),
    Math.abs(endScreen.x - startScreen.x),
    Math.abs(endScreen.y - startScreen.y),
  );
  context.setLineDash([]);
}

function drawCalibration(context: CanvasRenderingContext2D): void {
  if (props.calibrationPoints.length === 0) return;
  const first = toScreen(props.calibrationPoints[0]);
  context.beginPath();
  context.arc(first.x, first.y, 5, 0, Math.PI * 2);
  context.fillStyle = '#f9a825';
  context.fill();
  if (props.calibrationPoints.length > 1) {
    const second = toScreen(props.calibrationPoints[1]);
    context.beginPath();
    context.moveTo(first.x, first.y);
    context.lineTo(second.x, second.y);
    context.strokeStyle = '#f9a825';
    context.lineWidth = 2;
    context.stroke();
  }
}

function drawRuler(context: CanvasRenderingContext2D): void {
  if (props.rulerPoints.length === 0) return;
  const screens = props.rulerPoints.map((point) => toScreen(point));
  context.beginPath();
  screens.forEach((point, index) => {
    if (index === 0) {
      context.moveTo(point.x, point.y);
    } else {
      context.lineTo(point.x, point.y);
    }
  });
  if (hoverPoint.value && screens.length > 0) {
    const hover = toScreen(hoverPoint.value);
    context.lineTo(hover.x, hover.y);
  }
  context.strokeStyle = '#f9a825';
  context.lineWidth = 2;
  context.setLineDash([5, 4]);
  context.stroke();
  context.setLineDash([]);
  for (const point of screens) {
    context.beginPath();
    context.arc(point.x, point.y, 4, 0, Math.PI * 2);
    context.fillStyle = '#f9a825';
    context.fill();
  }
  if (props.rulerLabel && screens.length > 1) {
    const last = screens[screens.length - 1];
    context.font = '12px Roboto, sans-serif';
    const width = context.measureText(props.rulerLabel).width + 12;
    context.fillStyle = 'rgba(255, 255, 255, 0.9)';
    context.fillRect(last.x + 8, last.y - 22, width, 20);
    context.fillStyle = '#5d4037';
    context.textBaseline = 'middle';
    context.fillText(props.rulerLabel, last.x + 14, last.y - 12);
  }
}

/** Холст реально показан: скрытая панель не должна тратить кадры. */
function isCanvasVisible(): boolean {
  const element = wrapper.value;

  return element !== null && element.clientWidth > 0 && element.clientHeight > 0;
}

function resizeCanvas(): void {
  const element = canvas.value;
  const container = wrapper.value;
  const context = element?.getContext('2d');
  if (!element || !container || !context) return;
  const width = Math.floor(container.clientWidth);
  const height = Math.floor(container.clientHeight);
  // Скрытая панель не должна сжимать канвас до 1×1: при возврате вид
  // пересчитывался бы от мусорного размера, а цикл ряби продолжал кадры.
  if (width <= 0 || height <= 0) {
    stopFlow();

    return;
  }
  if (width === lastSize.width && height === lastSize.height) {
    if (flowAvailable.value) startFlow();
    scheduleDraw();

    return;
  }
  lastSize = { width, height };
  const dpr = window.devicePixelRatio || 1;
  element.width = Math.round(width * dpr);
  element.height = Math.round(height * dpr);
  element.style.width = `${width}px`;
  element.style.height = `${height}px`;
  emit('resize', lastSize);
  draw();
  if (flowAvailable.value) startFlow();
}

function screenPointOf(event: MouseEvent | WheelEvent): CanvasPoint {
  const element = canvas.value;
  if (!element) return { x: 0, y: 0 };
  const rect = element.getBoundingClientRect();

  return { x: event.clientX - rect.left, y: event.clientY - rect.top };
}

function onPointerDown(event: PointerEvent): void {
  try {
    canvas.value?.setPointerCapture(event.pointerId);
  } catch {
    // Синтетические события и некоторые браузеры не дают захват указателя.
  }
  pointerDown = true;
  panGestureActive = false;
  wheelActive = false;
  settleStartedAt = 0;
  cancelSettleRepaint();
  const screen = screenPointOf(event);
  emit('pointer-down', toWorld(screen), screen, event.button, event.altKey, event.shiftKey);
}

function onPointerMove(event: PointerEvent): void {
  const screen = screenPointOf(event);
  const point = toWorld(screen);
  hoverPoint.value = point;
  emit('pointer-move', point, screen, event.altKey, event.shiftKey);
  scheduleDraw();
}

function onPointerLeave(event: PointerEvent): void {
  if (props.viewMode) hoverPoint.value = null;
  clearHoverTarget();
  // Захват указателя обычно доставляет pointerup, но синтетические события и
  // часть браузеров его не дают: отпускание за холстом не должно оставлять
  // жест «висящим» и блокировать чёткую пересборку.
  if (event.buttons === 0) finishPointerGesture();
  scheduleDraw();
}

/** Запасной конец жеста: указатель отпустили вне холста без захвата. */
function onWindowPointerUp(event: PointerEvent): void {
  if (event.isPrimary === false) return;
  finishPointerGesture();
}

function onPointerUp(event: PointerEvent): void {
  const screen = screenPointOf(event);
  emit('pointer-up', toWorld(screen), screen);
  // Панорама закончилась: только теперь собираем чёткий слой. Короткий клик
  // вид не менял, поэтому пересборка не нужна.
  finishPointerGesture();
}

function onWheel(event: WheelEvent): void {
  event.preventDefault();
  wheelActive = true;
  emit('wheel', screenPointOf(event), event.deltaY);
}

function onDoubleClick(event: MouseEvent): void {
  emit('pointer-dblclick', toWorld(screenPointOf(event)));
}

function loadBaseImage(publicId: string | null | undefined): void {
  baseImage.value = null;
  if (!publicId) {
    scheduleDraw();

    return;
  }

  const image = new Image();
  image.onload = () => {
    baseImage.value = image;
    const variant = props.variant;
    if (
      variant?.baseFile &&
      (variant.baseFile.width === null || variant.baseFile.height === null) &&
      image.naturalWidth > 0 &&
      image.naturalHeight > 0
    ) {
      emit('base-size', { width: image.naturalWidth, height: image.naturalHeight });
    }
    scheduleDraw();
  };
  image.onerror = () => {
    baseImage.value = null;
    scheduleDraw();
  };
  image.src = getFileApi().getViewUrl(publicId);
}

watch(
  () => [props.map, props.variant] as const,
  () => {
    renderMap = props.map === null ? null : (toRaw(props.map) as MapDetail);
    renderVariant = props.variant === null ? null : (toRaw(props.variant) as MapVariant);
  },
  { immediate: true },
);
// Карта и вариант меняются ссылкой; правки внутри черновика ловит revision.
watch(() => [props.map, props.variant, props.route], invalidateStatic);
watch(() => props.revision, invalidateStatic);
watch(
  () => props.liveDrag,
  (value) => {
    invalidateStatic();
    if (value !== null) {
      stopFlow();
    } else if (flowAvailable.value) {
      startFlow();
    }
  },
);
watch(
  () => [props.selectedIds, props.marquee],
  () => scheduleDraw(),
);
// Штамп под перетаскиванием: при старте и конце статичный слой пересобирается
// без него и с ним, а движение рисует только динамический слой.
watch(() => props.liveSymbol?.id ?? null, invalidateStatic);
watch(() => props.symbolTick, scheduleDraw);
watch(() => props.selectedSymbolId, scheduleDraw);
watch(() => props.footprintEditing, scheduleDraw);
watch(() => props.footprintPreview, scheduleDraw, { deep: true });
watch(() => props.footprintAnchors, scheduleDraw, { deep: true });
watch(() => props.footprintHandles, scheduleDraw, { deep: true });
watch(() => props.footprintActive, scheduleDraw);
watch(() => props.showLabels, invalidateStatic);
watch(() => props.clipWorld, invalidateStatic);
// Вид — отдельно и неглубоко: панорама не должна обходить весь граф карты.
watch(
  () => [props.viewport.scale, props.viewport.offsetX, props.viewport.offsetY] as const,
  (next, previous) => {
    if (previous === undefined) {
      invalidateStatic();

      return;
    }
    staticDirty = true;
    // Вид меняется, пока зажат указатель, — это панорама. Перетаскивание
    // объекта в редакторе вид не двигает, поэтому его пересборку не тормозим.
    if (pointerDown) panGestureActive = true;
    // Любое движение вида — панорама или зум — сначала тянет прошлый слой,
    // а начисто сцена собирается после затишья. Иначе каждый pointermove
    // перерисовывает весь лес и карта отстаёт от курсора.
    scheduleSettleRepaint();
    scheduleDraw();
  },
);

watch(baseImage, invalidateStatic);
watch(
  () => [props.recognitionMask, props.recognitionPaths, props.recognitionExcluded],
  () => scheduleDraw(),
);

watch(
  () => [
    props.selected,
    props.selectedTarget,
    props.draftArea,
    props.draftLine,
    props.rectPoints,
    props.calibrationPoints,
    props.rulerPoints,
    props.rulerLabel,
  ],
  scheduleDraw,
  { deep: true },
);

watch(() => props.variant?.baseFile?.publicId, loadBaseImage, { immediate: true });

watch(
  flowAvailable,
  (value) => {
    if (value) {
      startFlow();
    } else {
      stopFlow();
    }
  },
  { immediate: true },
);

function mount(): void {
  const container = wrapper.value;
  if (!container) return;
  resizeObserver = new ResizeObserver(resizeCanvas);
  resizeObserver.observe(container);
  document.addEventListener('visibilitychange', onVisibilityChange);
  // Жест мог начаться на холсте, а закончиться за его пределами: без захвата
  // pointerup до холста не дойдёт, и слой остался бы растянутым.
  window.addEventListener('pointerup', onWindowPointerUp);
  window.addEventListener('pointercancel', onWindowPointerUp);
  resizeCanvas();
  // Иконки узлов рисуются шрифтом mdi: после его загрузки кэш символов
  // перечитывается, иначе первый кадр может остаться с «тофу».
  void document.fonts?.ready.then(() => {
    mapNodeIconService.clear();
    scheduleDraw();
  });
}

function unmount(): void {
  document.removeEventListener('visibilitychange', onVisibilityChange);
  window.removeEventListener('pointerup', onWindowPointerUp);
  window.removeEventListener('pointercancel', onWindowPointerUp);
  stopFlow();
  resizeObserver?.disconnect();
  resizeObserver = null;
  cancelWorldTask();
  worldCanvas = null;
  worldDirty = true;
  if (settleTimer !== null) {
    clearTimeout(settleTimer);
    settleTimer = null;
  }
  if (frame !== 0) {
    cancelAnimationFrame(frame);
    frame = 0;
  }
}

onMounted(mount);
onUnmounted(unmount);
</script>

<template>
  <div ref="wrapper" class="map-canvas" :style="{ cursor: canvasCursor }">
    <canvas
      ref="canvas"
      class="map-canvas__surface"
      @pointerdown="onPointerDown"
      @pointermove="onPointerMove"
      @pointerup="onPointerUp"
      @pointercancel="onPointerUp"
      @pointerleave="onPointerLeave"
      @dblclick="onDoubleClick"
      @wheel="onWheel"
      @contextmenu.prevent
    />
  </div>
</template>

<style scoped>
.map-canvas {
  position: relative;
  width: 100%;
  height: 100%;
  overflow: hidden;
  border-radius: 8px;
  background: #ece7db;
  touch-action: none;
}

.map-canvas__surface {
  display: block;
}
</style>
