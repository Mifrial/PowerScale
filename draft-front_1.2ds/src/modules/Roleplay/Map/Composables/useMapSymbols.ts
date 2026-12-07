import { computed, ref } from 'vue';
import type { Ref } from 'vue';
import { getActivePinia } from 'pinia';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import { useUserStore } from '@/modules/Core/User/init';
import type { MapDraftApi } from '@/modules/Roleplay/Map/Composables/useMapDraft';
import type { MapArea } from '@/modules/Roleplay/Map/Dto/MapArea';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapHandle } from '@/modules/Roleplay/Map/Dto/MapHandle';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol, MapSymbolContourZone, MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSymbolMirror } from '@/modules/Roleplay/Map/Enum/MapSymbolMirror';
import {
  MAP_SYMBOL_BRUSH,
  MAP_SYMBOL_COLLECTION,
  MAP_SYMBOL_SCALE,
  mapSymbolBrushOf,
  mapSymbolSizeOf,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import {
  MAP_SCATTER_LIMITS,
  MAP_SCATTER_PRESETS,
  isMapScatterPreset,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SCATTER';
import { MAP_CANVAS_CONFIG } from '@/modules/Roleplay/Map/Constant/Canvas/MAP_CANVAS_CONFIG';
import {
  mapDecorService,
  mapGeometryService,
  mapSettlementService,
  mapSymbolPainter,
} from '@/modules/Roleplay/Map/init';
import { symbolLocalToWorld, symbolWorldToLocal } from '@/modules/Roleplay/Map/Service/MapSymbolPainter';
import { symbolDefaults, zeroHandle } from '@/modules/Roleplay/Map/Service/MapSymbolTemplate';
import { MapSymbolContourFitter } from '@/modules/Roleplay/Map/Service/MapSymbolContourFitter';
import { MAP_SYMBOL_CONTOUR } from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL_CONTOUR';
import { MapSpriteAnchorService } from '@/modules/Roleplay/Map/Service/MapSpriteAnchorService';
import { getFileApi } from '@/modules/Core/File/init';
import { stampPointsAlong } from '@/modules/Roleplay/Map/Utils/symbolStamp';
import { pickBrushVariant } from '@/modules/Roleplay/Map/Utils/pickBrushVariant';
import { clampInt } from '@/modules/Roleplay/Map/Utils/clampInt';
import { getAssetApi } from '@/modules/Library/Asset/init';

/** Ручки вершины контура в мире. */
export interface MapFootprintHandle {
  /** Вершина, от которой отложены ручки. */
  point: MapPoint;
  /** Конец входящей ручки; совпадает с вершиной, если ручки нет. */
  in: MapPoint;
  /** Конец исходящей ручки. */
  out: MapPoint;
}

/** Запрос рассыпки по области. */
export interface MapScatterRequest {
  preset: string;
  density?: number;
  scale?: number;
  seed?: number;
  /** Свой набор ассетов; пусто — слои пресета. */
  layers?: { code: string; share: number }[];
}

/** Зависимости редактора штампов. */
interface MapSymbolsOptions {
  map: Ref<MapDetail | null>;
  draft: MapDraftApi;
  /** Текущий вариант: рассыпка идёт по его контуру. */
  variantId?: Ref<number | null>;
}

/** Порядок видов в палитре: поселения, деревья, камни, горы, прочее. */
const KIND_ORDER: Record<string, number> = {
  settlement: 0,
  tree: 1,
  rock: 2,
  mountain: 3,
};

/**
 * Редактор штампов: палитра библиотеки, кисть с шагом и выделение.
 *
 * Штампы живут на уровне карты, а не варианта: лес и город не переезжают
 * при смене эпохи. Кисть ставит отпечатки одной транзакцией истории, поэтому
 * весь мазок отменяется одним Ctrl+Z.
 */
export function useMapSymbols(params: MapSymbolsOptions) {
  const items = ref<AssetItem[]>([]);
  const loading = ref(false);
  const error = ref<string | null>(null);
  /** Вооружённый штамп: что поставит клик по карте. */
  const asset = ref<AssetItem | null>(null);
  /** Группа кисти-набора: клик ставит случайный вариант этой группы. */
  const brushGroup = ref<string | null>(null);
  const scale = ref(100);
  const rotation = ref(0);
  const mirror = ref<MapSymbolMirror>('none');
  /** Шаг кисти в процентах высоты спрайта. */
  const spacing = ref<number>(MAP_SYMBOL_BRUSH.spacing);
  const selectedId = ref<number | null>(null);
  /** Растёт при движении штампа: холст перерисовывает динамический слой. */
  const tick = ref(0);
  /** Итог последней рассыпки: показывается в панели. */
  const lastScatter = ref<string | null>(null);
  /** Рисование контура выбранного штампа. */
  const footprintEditing = ref(false);
  /** Идёт запись контура в шаблон ассета. */
  const templateSaving = ref(false);
  /** Какая зона редактируется: основание, передний план, земля или тень. */
  const footprintZone = ref<MapSymbolContourZone>('base');
  const footprintSymbolId = ref<number | null>(null);
  const footprintDraft = ref<MapPoint[] | null>(null);
  const footprintHandlesDraft = ref<MapHandle[] | null>(null);
  const contourFitter = new MapSymbolContourFitter();
  const anchorService = new MapSpriteAnchorService();

  let drag: { id: number; start: MapPoint; x: number; y: number } | null = null;
  const dragId = ref<number | null>(null);
  let stroke = false;
  let lastStamp: MapPoint | null = null;
  let strokeIds: number[] = [];
  let loadToken = 0;
  /** Прошлый вариант кисти: соседние отпечатки не повторяются. */
  let lastBrushId: number | null = null;

  const selected = computed<MapSymbol | null>(() => {
    const id = selectedId.value;
    if (id === null) return null;

    return params.map.value?.symbols.find((symbol) => symbol.id === id) ?? null;
  });

  /** Перетаскиваемый штамп: динамический слой рисует его поверх статичного. */
  const liveSymbol = computed<MapSymbol | null>(() => (dragId.value === null ? null : selected.value));

  /** Высота выбранного штампа в мире, px. */
  const selectedHeight = computed<number>(() => {
    const symbol = selected.value;
    if (symbol === null) return 0;

    return Math.round(mapSymbolSizeOf(symbol.assetMeta) * (symbol.scale / 100));
  });

  /** Черновик контура в мировых координатах: его рисует холст. */
  const footprintPreview = computed<MapPoint[]>(() => {
    const symbol = selected.value;
    const points = footprintDraft.value;
    if (!footprintEditing.value || symbol === null || points === null) return [];
    const flat = mapGeometryService.flattenContour(points, footprintHandlesDraft.value ?? []);

    return flat.map((point) => symbolLocalToWorld(symbol, point));
  });

  /** Вершины черновика в мире: ручки контура рисуются отдельно от кривой. */
  const footprintAnchors = computed<MapPoint[]>(() => {
    const symbol = selected.value;
    const points = footprintDraft.value;
    if (!footprintEditing.value || symbol === null || points === null) return [];

    return points.map((point) => symbolLocalToWorld(symbol, point));
  });

  /** Ручки черновика в мире: начало и конец смещения от вершины. */
  const footprintHandlesWorld = computed<MapFootprintHandle[]>(() => {
    const symbol = selected.value;
    const points = footprintDraft.value;
    if (!footprintEditing.value || symbol === null || points === null) return [];
    const handles = footprintHandlesDraft.value ?? [];

    return points.map((point, index) => {
      const handle = handles[index] ?? zeroHandle();

      return {
        point: symbolLocalToWorld(symbol, point),
        in: symbolLocalToWorld(symbol, [point[0] + handle.in[0], point[1] + handle.in[1]]),
        out: symbolLocalToWorld(symbol, [point[0] + handle.out[0], point[1] + handle.out[1]]),
      };
    });
  });

  /** Высота спрайта при масштабе 100 %. */
  function sizeOf(item: AssetItem | null): number {
    return mapSymbolSizeOf((item?.meta ?? {}) as MapSymbolMeta);
  }

  /** Можно ли менять шаблон ассета: личный — свой, общий — только bypass. */
  function canEditAsset(item: AssetItem): boolean {
    if (!item.isShared) return true;
    if (getActivePinia() === undefined) return false;

    return useUserStore().currentUser?.bypass === true;
  }

  /** Есть ли у выбранного штампа право записать контур в шаблон ассета. */
  const canSaveTemplate = computed<boolean>(() => {
    const symbol = selected.value;
    if (symbol === null) return false;
    const item = items.value.find((candidate) => candidate.id === symbol.assetId);

    return item !== undefined && canEditAsset(item);
  });

  /** Варианты кисти-набора: только ассеты группы с картинкой. */
  function brushItems(group: string): AssetItem[] {
    return items.value.filter(
      (item) => mapSymbolBrushOf((item.meta ?? {}) as MapSymbolMeta) === group && item.filePublicId !== null,
    );
  }

  /** Границы мира: штамп не должен уезжать за подложку текущего варианта. */
  function worldSize(): { width: number; height: number } {
    const detail = params.map.value;
    const currentId = currentVariantId();
    const variant =
      detail?.variants.find((candidate) => candidate.id === currentId) ??
      detail?.variants.find((candidate) => candidate.isDefault) ??
      detail?.variants[0];
    const width = variant?.baseFile?.width;
    const height = variant?.baseFile?.height;

    return {
      width: typeof width === 'number' && width > 0 ? width : MAP_CANVAS_CONFIG.fallbackWidth,
      height: typeof height === 'number' && height > 0 ? height : MAP_CANVAS_CONFIG.fallbackHeight,
    };
  }

  /** Округляет и зажимает точку в границах мира. */
  function clampPoint(point: MapPoint): MapPoint {
    const bounds = worldSize();

    return [clampInt(point[0], 0, bounds.width, 0), clampInt(point[1], 0, bounds.height, 0)];
  }

  /** Вариант, по контуру которого идёт рассыпка. */
  function currentVariantId(): number | null {
    const explicit = params.variantId?.value;
    if (typeof explicit === 'number') return explicit;
    const detail = params.map.value;
    const variant = detail?.variants.find((candidate) => candidate.isDefault) ?? detail?.variants[0];

    return variant?.id ?? null;
  }

  /** Шаг кисти в мировых пикселях для вооружённого штампа. */
  function spacingPixels(): number {
    const height = sizeOf(asset.value) * (scale.value / 100);

    return Math.max(1, height * (spacing.value / 100));
  }

  /** Загружает палитру: личные и общие штампы коллекции. */
  async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    const token = ++loadToken;
    try {
      const collection = MAP_SYMBOL_COLLECTION;
      const [personal, shared] = await Promise.all([
        getAssetApi().findPage({
          collectionModule: collection.module,
          collectionCode: collection.code,
          scope: 'personal',
          limit: 100,
          offset: 0,
        }),
        getAssetApi().findPage({
          collectionModule: collection.module,
          collectionCode: collection.code,
          scope: 'shared',
          limit: 100,
          offset: 0,
        }),
      ]);
      if (token !== loadToken) return;
      const seen = new Set<number>();
      items.value = [...personal.items, ...shared.items]
        .filter((item) => {
          if (item.filePublicId === null || seen.has(item.id)) return false;
          seen.add(item.id);

          return true;
        })
        .sort(
          (left, right) =>
            (KIND_ORDER[String(left.meta?.kind ?? '')] ?? 9) - (KIND_ORDER[String(right.meta?.kind ?? '')] ?? 9) ||
            left.name.localeCompare(right.name, 'ru'),
        );
      const armedId = asset.value?.id ?? null;
      if (brushGroup.value !== null) {
        // Набор переподбирается по свежей палитре: ассет могли залить позже.
        asset.value = brushItems(brushGroup.value)[0] ?? null;
        if (asset.value === null) brushGroup.value = null;
      } else if (armedId !== null) {
        asset.value = items.value.find((item) => item.id === armedId) ?? null;
      }
    } catch (caught) {
      if (token !== loadToken) return;
      error.value = caught instanceof Error ? caught.message : 'Не удалось загрузить штампы';
    } finally {
      if (token === loadToken) loading.value = false;
    }
  }

  /** Вооружает кисть выбранным ассетом. */
  function pick(item: AssetItem): void {
    if (item.filePublicId === null) {
      error.value = `У ассета «${item.name}» нет картинки`;

      return;
    }
    asset.value = item;
    brushGroup.value = null;
    error.value = null;
  }

  /** Вооружает кисть набором: каждый клик ставит случайный вариант группы. */
  function pickGroup(group: string): void {
    const candidates = brushItems(group);
    if (candidates.length === 0) {
      error.value = 'Для этого набора в библиотеке нет спрайтов';

      return;
    }
    asset.value = candidates[0];
    brushGroup.value = group;
    lastBrushId = null;
    error.value = null;
  }

  function setScale(value: number): void {
    scale.value = clampInt(value, MAP_SYMBOL_SCALE.min, MAP_SYMBOL_SCALE.max, 100);
  }

  function setRotation(value: number): void {
    rotation.value = clampInt(value, 0, 359, 0);
  }

  function setMirror(value: MapSymbolMirror): void {
    mirror.value = value;
  }

  function setSpacing(value: number): void {
    spacing.value = clampInt(value, MAP_SYMBOL_BRUSH.spacingMin, MAP_SYMBOL_BRUSH.spacingMax, MAP_SYMBOL_BRUSH.spacing);
  }

  /** Ассет текущего отпечатка: у набора — случайный вариант группы. */
  function armedAsset(): AssetItem | null {
    if (brushGroup.value === null) return asset.value;
    const picked = pickBrushVariant(brushItems(brushGroup.value), lastBrushId, Math.random);
    if (picked === null) return null;
    lastBrushId = picked.id;

    return picked;
  }

  /** Ставит один отпечаток; null — кисть не вооружена. */
  function stamp(point: MapPoint): number | null {
    const armed = armedAsset();
    if (armed === null || armed.filePublicId === null) return null;
    if (mapSettlementService.isSettlementAsset(armed.meta as MapSymbolMeta | null | undefined)) {
      error.value = 'Поселение ставится через карточку, а не кистью';

      return null;
    }
    const [x, y] = clampPoint(point);
    const meta = (armed.meta ?? {}) as MapSymbolMeta;
    const id = params.draft.addSymbol({
      assetId: armed.id,
      assetPublicId: armed.filePublicId,
      assetMeta: meta,
      ...symbolDefaults(meta),
      x,
      y,
      scale: scale.value,
      rotation: rotation.value,
      mirror: mirror.value,
    });
    if (stroke && id !== 0) {
      strokeIds.push(id);
      // Внутри транзакции ревизия не растёт: холст пересобираем сами, иначе
      // отпечаток появится только после отпускания кнопки.
      params.draft.revision.value += 1;
    }

    return id === 0 ? null : id;
  }

  /**
   * Нажатие: выбрать существующий штамп или начать мазок.
   *
   * @param point Мировая точка.
   * @param forceStamp Ставить поверх, не выбирая.
   * @param selectOnly Только выбор и перенос: в обычном инструменте клик по
   * пустому месту не должен ставить штамп.
   */
  function onPointerDown(point: MapPoint, forceStamp = false, selectOnly = false): void {
    const hit = forceStamp ? null : mapSymbolPainter.hitTest(params.map.value?.symbols ?? [], point);
    if (hit !== null) {
      selectedId.value = hit.id;
      params.draft.beginHistory();
      drag = { id: hit.id, start: point, x: hit.x, y: hit.y };
      dragId.value = hit.id;

      return;
    }

    if (selectOnly) {
      selectedId.value = null;

      return;
    }

    if (asset.value === null) {
      error.value = 'Сначала выберите штамп или набор в палитре';

      return;
    }

    selectedId.value = null;
    params.draft.beginHistory();
    stroke = true;
    strokeIds = [];
    lastStamp = point;
    stamp(point);
  }

  /** Двигает размещение узла вместе со связанным штампом. */
  function syncLinkedNode(symbolId: number, point: MapPoint): void {
    const symbol = params.map.value?.symbols.find((candidate) => candidate.id === symbolId);
    if (symbol?.nodeId === null || symbol?.nodeId === undefined) return;
    const variantId = currentVariantId();
    if (variantId === null) return;
    params.draft.moveNode(symbol.nodeId, variantId, point);
  }

  /** Движение: перенос выбранного штампа или отпечатки с шагом кисти. */
  function onPointerMove(point: MapPoint): void {
    if (drag !== null) {
      const [x, y] = clampPoint([drag.x + point[0] - drag.start[0], drag.y + point[1] - drag.start[1]]);
      params.draft.updateSymbol(drag.id, { x, y });
      syncLinkedNode(drag.id, [x, y]);
      tick.value += 1;

      return;
    }

    if (!stroke || lastStamp === null) return;
    const points = stampPointsAlong(lastStamp, point, spacingPixels());
    for (const stampPoint of points) stamp(stampPoint);
    if (points.length > 0) lastStamp = points[points.length - 1];
  }

  /** Отпускание: мазок и перенос закрываются одним шагом истории. */
  function onPointerUp(): void {
    if (drag !== null) {
      drag = null;
      dragId.value = null;
      params.draft.endHistory();

      return;
    }

    if (stroke) {
      stroke = false;
      lastStamp = null;
      strokeIds = [];
      params.draft.endHistory();
    }
  }

  /** Снимает выделение и незавершённый жест. */
  function cancel(): void {
    if (drag !== null) {
      const current = drag;
      drag = null;
      dragId.value = null;
      params.draft.updateSymbol(current.id, { x: current.x, y: current.y });
      syncLinkedNode(current.id, [current.x, current.y]);
      params.draft.cancelHistory();
    }
    if (stroke) {
      stroke = false;
      lastStamp = null;
      if (strokeIds.length > 0) params.draft.removeSymbols(strokeIds);
      strokeIds = [];
      params.draft.cancelHistory();
    }
    selectedId.value = null;
    cancelFootprint();
    error.value = null;
  }

  function select(id: number | null): void {
    if (id !== selectedId.value) cancelFootprint();
    selectedId.value = id;
  }

  /** Штамп под точкой: обычный инструмент тоже выбирает штампы. */
  function hitTest(point: MapPoint): MapSymbol | null {
    return mapSymbolPainter.hitTest(params.map.value?.symbols ?? [], point);
  }

  /** Высота выбранного штампа в пикселях мира. */
  function setSelectedHeight(height: number): void {
    const symbol = selected.value;
    if (symbol === null) return;
    const base = mapSymbolSizeOf(symbol.assetMeta);
    updateSelected({
      scale: clampInt(Math.round((height / base) * 100), MAP_SYMBOL_SCALE.min, MAP_SYMBOL_SCALE.max, 100),
    });
  }

  /** Фактический контур зоны: без подстановок и производных форм. */
  function zoneContour(
    symbol: MapSymbol,
    zone: MapSymbolContourZone,
  ): { points: MapPoint[] | null; handles: MapHandle[] | null } {
    switch (zone) {
      case 'front':
        return { points: symbol.front ?? null, handles: symbol.frontHandles ?? null };
      case 'trampled':
        return { points: symbol.trampledFootprint ?? null, handles: symbol.trampledHandles ?? null };
      case 'shadow':
        return { points: symbol.shadowFootprint ?? null, handles: symbol.shadowHandles ?? null };
      default:
        return { points: symbol.footprint ?? null, handles: symbol.footprintHandles ?? null };
    }
  }

  /**
   * Стартовый контур для правки.
   *
   * Земля и тень не нарисованы — начинаем с контура основания: тянуть готовую
   * кривую проще, чем расставлять вершины с нуля.
   */
  function zoneSeed(
    symbol: MapSymbol,
    zone: MapSymbolContourZone,
  ): { points: MapPoint[]; handles: MapHandle[] | null } {
    const own = zoneContour(symbol, zone);
    if (own.points !== null && own.points.length >= 3) return { points: own.points, handles: own.handles };
    if (zone === 'trampled' || zone === 'shadow') {
      const base = zoneContour(symbol, 'base');
      if (base.points !== null && base.points.length >= 3) return { points: base.points, handles: base.handles };
    }

    return { points: [], handles: null };
  }

  /** Поля штампа для зоны: вершины и ручки соответствующего контура. */
  function zoneFields(
    zone: MapSymbolContourZone,
    points: MapPoint[] | null,
    handles: MapHandle[] | null,
  ): Partial<
    Pick<
      MapSymbol,
      | 'footprint'
      | 'footprintHandles'
      | 'front'
      | 'frontHandles'
      | 'trampledFootprint'
      | 'trampledHandles'
      | 'shadowFootprint'
      | 'shadowHandles'
    >
  > {
    switch (zone) {
      case 'front':
        return { front: points, frontHandles: handles };
      case 'trampled':
        return { trampledFootprint: points, trampledHandles: handles };
      case 'shadow':
        return { shadowFootprint: points, shadowHandles: handles };
      default:
        return { footprint: points, footprintHandles: handles };
    }
  }

  /** Начинает редактирование контура: существующий контур загружается в черновик. */
  function beginFootprint(zone: MapSymbolContourZone = 'base'): void {
    const symbol = selected.value;
    if (symbol === null) return;
    const seed = zoneSeed(symbol, zone);
    const points = seed.points.map((point) => [point[0], point[1]] as MapPoint);
    footprintSymbolId.value = symbol.id;
    footprintZone.value = zone;
    footprintDraft.value = points;
    footprintHandlesDraft.value = normalizeHandles(seed.handles, points.length);
    footprintEditing.value = true;
    params.draft.revision.value += 1;
  }

  /** Добавляет точку контура по мировой точке. */
  function addFootprintPoint(point: MapPoint): void {
    const symbol = selected.value;
    if (!footprintEditing.value || symbol === null || symbol.id !== footprintSymbolId.value) return;
    const local = footprintLocal(symbol, point);
    const draft = footprintDraft.value ?? [];
    // Двойной клик завершает рисование, но сначала даёт два одинаковых клика:
    // второй точку не добавляет, иначе в контуре остаётся дубль.
    const previous = draft[draft.length - 1];
    if (previous !== undefined && Math.hypot(previous[0] - local[0], previous[1] - local[1]) < 1) return;
    const points = [...draft, local];
    footprintDraft.value = points;
    footprintHandlesDraft.value = normalizeHandles(footprintHandlesDraft.value, points.length);
    params.draft.revision.value += 1;
  }

  /** Двигает вершину черновика. */
  function setFootprintPoint(index: number, point: MapPoint): void {
    const symbol = selected.value;
    const points = footprintDraft.value;
    if (!footprintEditing.value || symbol === null || symbol.id !== footprintSymbolId.value || points === null) return;
    if (index < 0 || index >= points.length) return;
    footprintDraft.value = points.map((current, position) =>
      position === index ? footprintLocal(symbol, point) : current,
    );
    params.draft.revision.value += 1;
  }

  /**
   * Двигает ручку вершины.
   *
   * По умолчанию вторая ручка зеркальна: кривая остаётся гладкой. Alt
   * освобождает её — так на контуре появляется излом.
   */
  function setFootprintHandle(index: number, side: 'in' | 'out', point: MapPoint, mirror = true): void {
    const symbol = selected.value;
    const points = footprintDraft.value;
    if (!footprintEditing.value || symbol === null || symbol.id !== footprintSymbolId.value || points === null) return;
    if (index < 0 || index >= points.length) return;
    const anchor = points[index];
    const local = footprintLocal(symbol, point);
    const offset: MapPoint = [roundTenth(local[0] - anchor[0]), roundTenth(local[1] - anchor[1])];
    const handles = normalizeHandles(footprintHandlesDraft.value, points.length);
    handles[index] = { ...handles[index], [side]: offset };
    if (mirror) {
      handles[index] = {
        ...handles[index],
        [side === 'in' ? 'out' : 'in']: [-offset[0], -offset[1]],
      };
    }
    footprintHandlesDraft.value = handles;
    params.draft.revision.value += 1;
  }

  /** Вставляет вершину в ребро после точки `index`. */
  function insertFootprintPoint(index: number, point: MapPoint): void {
    const symbol = selected.value;
    const points = footprintDraft.value;
    if (!footprintEditing.value || symbol === null || symbol.id !== footprintSymbolId.value || points === null) return;
    if (index < 0 || index >= points.length) return;
    const next = [...points];
    next.splice(index + 1, 0, footprintLocal(symbol, point));
    const handles = normalizeHandles(footprintHandlesDraft.value, points.length);
    handles.splice(index + 1, 0, zeroHandle());
    footprintDraft.value = next;
    footprintHandlesDraft.value = handles;
    params.draft.revision.value += 1;
  }

  /** Удаляет вершину, если в контуре останется хотя бы три точки. */
  function removeFootprintPoint(index: number): void {
    const points = footprintDraft.value;
    if (!footprintEditing.value || points === null || points.length <= 3) return;
    if (index < 0 || index >= points.length) return;
    footprintDraft.value = points.filter((_, position) => position !== index);
    footprintHandlesDraft.value = normalizeHandles(footprintHandlesDraft.value, points.length).filter(
      (_, position) => position !== index,
    );
    params.draft.revision.value += 1;
  }

  /**
   * Сглаживает черновик: ручки считаются по соседним вершинам.
   *
   * Замкнутый контур не имеет концов, поэтому гладкими становятся все вершины.
   * Это действие по запросу: по умолчанию точки ставятся углами.
   */
  function smoothFootprint(): void {
    const points = footprintDraft.value;
    if (!footprintEditing.value || points === null || points.length < 3) return;
    footprintHandlesDraft.value = points.map((point, index) => {
      const previous = points[(index - 1 + points.length) % points.length];
      const next = points[(index + 1) % points.length];
      const tangentX = next[0] - previous[0];
      const tangentY = next[1] - previous[1];
      const length = Math.hypot(tangentX, tangentY);
      if (length === 0) return zeroHandle();
      const before = Math.hypot(point[0] - previous[0], point[1] - previous[1]) / 3;
      const after = Math.hypot(next[0] - point[0], next[1] - point[1]) / 3;
      const unitX = tangentX / length;
      const unitY = tangentY / length;

      return {
        in: [roundTenth(-unitX * before), roundTenth(-unitY * before)],
        out: [roundTenth(unitX * after), roundTenth(unitY * after)],
      };
    });
    params.draft.revision.value += 1;
  }

  /** Убирает изгибы: контур становится многоугольником с прямыми рёбрами. */
  function cornerFootprint(): void {
    const points = footprintDraft.value;
    if (!footprintEditing.value || points === null) return;
    footprintHandlesDraft.value = points.map(() => zeroHandle());
    params.draft.revision.value += 1;
  }

  /** Начинает черновик с пустого места: вершины ставятся кликами по карте. */
  function resetFootprintDraft(): void {
    if (!footprintEditing.value) return;
    footprintDraft.value = [];
    footprintHandlesDraft.value = [];
    params.draft.revision.value += 1;
  }

  /** Завершает контур: меньше трёх точек не сохраняем. */
  function finishFootprint(): void {
    const symbol = selected.value;
    const points = footprintDraft.value;
    if (symbol !== null && points !== null && points.length >= 3) {
      const handles = normalizeHandles(footprintHandlesDraft.value, points.length);
      params.draft.updateSymbol(symbol.id, zoneFields(footprintZone.value, points, handles));
    }
    resetFootprintEditing();
  }

  /** Отменяет рисование контура. */
  function cancelFootprint(): void {
    if (!footprintEditing.value) return;
    resetFootprintEditing();
    params.draft.revision.value += 1;
  }

  /** Сбрасывает состояние редактирования контура. */
  function resetFootprintEditing(): void {
    footprintEditing.value = false;
    footprintDraft.value = null;
    footprintHandlesDraft.value = null;
    footprintSymbolId.value = null;
    footprintZone.value = 'base';
  }

  /** Убирает контур у выбранного штампа. */
  function clearFootprint(zone: MapSymbolContourZone = 'base'): void {
    if (selected.value === null) return;
    updateSelected(zoneFields(zone, null, null));
  }

  /**
   * Строит гладкий контур по силуэту спрайта.
   *
   * Автоконтур по альфе повторяет внешнюю кромку подробно, а для земли нужен
   * спокойный овал из десятка вершин: его видно и можно править руками.
   */
  async function fitFootprint(zone: MapSymbolContourZone = 'base'): Promise<boolean> {
    const symbol = selected.value;
    if (symbol === null || symbol.assetPublicId === null) {
      error.value = 'У штампа нет картинки';

      return false;
    }
    try {
      const image = await loadSprite(getFileApi().getViewUrl(symbol.assetPublicId));
      const anchor = anchorService.of(symbol.assetPublicId, image);
      if (anchor.alpha === undefined) throw new Error('Силуэт спрайта недоступен');
      const fitted = contourFitter.fit(anchor.alpha, anchor.width, anchor.height, {
        size: mapSymbolSizeOf(symbol.assetMeta),
        bottomInset: anchor.bottomInset,
        margin: zone === 'trampled' ? MAP_SYMBOL_CONTOUR.trampledMargin : MAP_SYMBOL_CONTOUR.margin,
      });
      if (fitted === null) throw new Error('Не удалось построить контур по силуэту');

      if (footprintEditing.value && symbol.id === footprintSymbolId.value) {
        footprintDraft.value = fitted.path;
        footprintHandlesDraft.value = fitted.handles;
        params.draft.revision.value += 1;
      } else {
        updateSelected(zoneFields(zone, fitted.path, fitted.handles));
      }
      error.value = null;

      return true;
    } catch (caught) {
      error.value = caught instanceof Error ? caught.message : 'Не удалось построить контур по силуэту';

      return false;
    }
  }

  /** Поля шаблона для зоны: только нарисованный контур и его ручки. */
  function templateFields(zone: MapSymbolContourZone, symbol: MapSymbol): Record<string, unknown> {
    const source = zoneContour(symbol, zone);
    if (source.points === null || source.points.length < 3) return {};
    switch (zone) {
      case 'front':
        return { front: source.points, frontHandles: source.handles ?? [] };
      case 'trampled':
        return { trampledFootprint: source.points, trampledHandles: source.handles ?? [] };
      case 'shadow':
        return { shadowFootprint: source.points, shadowHandles: source.handles ?? [] };
      default:
        return { footprint: source.points, footprintHandles: source.handles ?? [] };
    }
  }

  /** Записывает мету ассета; права и ошибки — общие для всех шаблонов. */
  async function writeTemplate(patch: Record<string, unknown>): Promise<boolean> {
    const symbol = selected.value;
    if (symbol === null) return false;
    const item = items.value.find((candidate) => candidate.id === symbol.assetId);
    if (item === undefined) {
      error.value = 'Ассет штампа не найден в палитре';

      return false;
    }
    if (!canEditAsset(item)) {
      error.value = 'Общий ассет: нужны права администратора';

      return false;
    }

    templateSaving.value = true;
    try {
      const meta = { ...(item.meta ?? {}), ...patch };
      const updated = await getAssetApi().update(item.id, item.name, meta);
      items.value = items.value.map((candidate) => (candidate.id === updated.id ? updated : candidate));
      if (asset.value?.id === updated.id) asset.value = updated;
      error.value = null;

      return true;
    } catch (caught) {
      error.value = caught instanceof Error ? caught.message : 'Не удалось сохранить шаблон';

      return false;
    } finally {
      templateSaving.value = false;
    }
  }

  /**
   * Копирует контур зоны выбранного штампа в шаблон его ассета.
   *
   * Шаблон — данные потребителя в `asset_item.meta`: новые штампы этого
   * спрайта получат контур сразу при постановке. Это запись библиотеки, а не
   * карты, поэтому в историю карты она не попадает.
   *
   * @param zone Какой контур запоминаем.
   *
   * @returns true, если шаблон сохранён.
   */
  async function saveContourToAsset(zone: MapSymbolContourZone = 'base'): Promise<boolean> {
    const symbol = selected.value;
    if (symbol === null) return false;
    const fields = templateFields(zone, symbol);
    // У земли и основания без контура всё равно есть что запомнить: флаг.
    if (Object.keys(fields).length === 0 && (zone === 'front' || zone === 'shadow')) {
      error.value = 'Контур ещё не нарисован';

      return false;
    }
    if (zone === 'base' || zone === 'trampled') fields.trampled = symbol.trampled === true;

    return writeTemplate(fields);
  }

  /** Запоминает весь вид поселения: силуэт, землю, тень и флаг земли. */
  async function saveSymbolTemplate(): Promise<boolean> {
    const symbol = selected.value;
    if (symbol === null) return false;

    return writeTemplate({
      ...templateFields('base', symbol),
      ...templateFields('trampled', symbol),
      ...templateFields('shadow', symbol),
      trampled: symbol.trampled === true,
    });
  }

  /** Ручки по числу вершин: недостающие — нулевые. */
  function normalizeHandles(handles: MapHandle[] | null | undefined, count: number): MapHandle[] {
    const source = handles ?? [];

    return Array.from({ length: count }, (_, index) => {
      const handle = source[index];
      if (!handle) return zeroHandle();

      return {
        in: [roundTenth(handle.in[0]), roundTenth(handle.in[1])],
        out: [roundTenth(handle.out[0]), roundTenth(handle.out[1])],
      };
    });
  }

  /** Округление координаты до 0.1 px: сервер хранит контур с той же точностью. */
  function roundTenth(value: number): number {
    const rounded = Math.round(value * 10) / 10;

    return rounded === 0 ? 0 : rounded;
  }

  /** Мировая точка → локальная точка контура с округлением до 0.1 px. */
  function footprintLocal(symbol: MapSymbol, point: MapPoint): MapPoint {
    const local = symbolWorldToLocal(symbol, point);

    return [roundTenth(local[0]), roundTenth(local[1])];
  }

  /** Загружает картинку спрайта для замера силуэта. */
  function loadSprite(url: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
      const image = new Image();
      image.onload = () => resolve(image);
      image.onerror = () => reject(new Error('Не удалось загрузить спрайт'));
      image.src = url;
    });
  }

  /** Меняет параметры выбранного штампа. */
  function updateSelected(
    fields: Partial<
      Pick<
        MapSymbol,
        | 'scale'
        | 'rotation'
        | 'mirror'
        | 'x'
        | 'y'
        | 'footprint'
        | 'footprintHandles'
        | 'front'
        | 'frontHandles'
        | 'trampledFootprint'
        | 'trampledHandles'
        | 'shadowFootprint'
        | 'shadowHandles'
        | 'trampled'
      >
    >,
  ): void {
    const id = selectedId.value;
    if (id === null) return;
    const next = { ...fields };
    if (next.scale !== undefined) next.scale = clampInt(next.scale, MAP_SYMBOL_SCALE.min, MAP_SYMBOL_SCALE.max, 100);
    if (next.rotation !== undefined) next.rotation = clampInt(next.rotation, 0, 359, 0);
    params.draft.updateSymbol(id, next);
  }

  function removeSelected(): void {
    const id = selectedId.value;
    if (id === null) return;
    params.draft.removeSymbol(id);
    selectedId.value = null;
    cancelFootprint();
  }

  /**
   * Рассыпает пресет штампов внутри контура области.
   *
   * Одна транзакция истории: Ctrl+Z снимает всю рассыпку целиком. Точки
   * детерминированы зерном, поэтому повтор с тем же зерном даёт ту же картину.
   *
   * @param area Область, внутри которой ставим штампы.
   * @param request Пресет и переопределения плотности, размера и зерна.
   *
   * @returns Сколько штампов добавлено.
   */
  async function scatterArea(area: MapArea, request: MapScatterRequest): Promise<number> {
    lastScatter.value = null;
    error.value = null;
    if (!isMapScatterPreset(request.preset)) {
      error.value = 'Неизвестный пресет рассыпки';

      return 0;
    }

    if (items.value.length === 0) await load();
    if (error.value !== null) return 0;

    const preset = MAP_SCATTER_PRESETS[request.preset];
    const layers = request.layers !== undefined && request.layers.length > 0 ? request.layers : preset.layers;
    const resolved: { item: AssetItem; share: number }[] = [];
    const missing: string[] = [];
    for (const layer of layers) {
      const item = items.value.find(
        (candidate) => candidate.meta?.code === layer.code && candidate.filePublicId !== null,
      );
      if (item) {
        resolved.push({ item, share: layer.share });
      } else {
        missing.push(layer.code);
      }
    }

    if (resolved.length === 0) {
      error.value = `Нет спрайтов для рассыпки: ${missing.join(', ')}`;

      return 0;
    }

    const variantId = currentVariantId();
    if (variantId === null) {
      error.value = 'У карты нет варианта';

      return 0;
    }

    const polygons = area.shapes
      .filter((shape) => shape.variantId === variantId && shape.isPresent && shape.path.length >= 3)
      .map((shape) => mapGeometryService.flattenContour(shape.path, shape.handles ?? []));
    if (polygons.length === 0) {
      error.value = 'Область не нарисована в текущем варианте';

      return 0;
    }

    const density = clampInt(
      request.density ?? preset.density,
      MAP_SCATTER_LIMITS.density.min,
      MAP_SCATTER_LIMITS.density.max,
      preset.density,
    );
    const scale = clampInt(
      request.scale ?? preset.scale,
      MAP_SCATTER_LIMITS.scale.min,
      MAP_SCATTER_LIMITS.scale.max,
      preset.scale,
    );
    const seed = clampInt(request.seed ?? 0, MAP_SCATTER_LIMITS.seed.min, MAP_SCATTER_LIMITS.seed.max, 0);
    const points = mapDecorService.scatterAssets(
      area.id,
      polygons,
      resolved.map(({ item, share }) => ({ code: String(item.meta?.code ?? ''), share })),
      { density, jitter: preset.jitter, seed },
    );
    if (points.length === 0) {
      error.value = 'Рассыпка не дала ни одного штампа';

      return 0;
    }

    const byCode = new Map(resolved.map(({ item }) => [String(item.meta?.code ?? ''), item]));
    const bounds = worldSize();
    params.draft.beginHistory();
    let added = 0;
    for (const point of points) {
      const item = byCode.get(point.code);
      if (!item || item.filePublicId === null) continue;
      const pointScale = clampInt(Math.round(scale * point.size), MAP_SYMBOL_SCALE.min, MAP_SYMBOL_SCALE.max, scale);
      const meta = (item.meta ?? {}) as MapSymbolMeta;
      params.draft.addSymbol({
        assetId: item.id,
        assetPublicId: item.filePublicId,
        assetMeta: meta,
        ...symbolDefaults(meta),
        x: clampInt(Math.round(point.x), 0, bounds.width, 0),
        y: clampInt(Math.round(point.y), 0, bounds.height, 0),
        scale: pointScale,
        rotation: 0,
        // Зеркало не выпадает: оно переворачивает запечённый свет, а
        // разнообразие дадут отдельные спрайты-варианты.
        mirror: 'none',
      });
      added += 1;
    }
    params.draft.endHistory();

    selectedId.value = null;
    if (added === 0) {
      error.value = 'Рассыпка не дала ни одного штампа';

      return 0;
    }

    lastScatter.value = `Рассыпано: ${added} штампов`;

    return added;
  }

  return {
    items,
    loading,
    error,
    asset,
    brushGroup,
    scale,
    rotation,
    mirror,
    spacing,
    selectedId,
    selected,
    liveSymbol,
    tick,
    lastScatter,
    footprintEditing,
    footprintZone,
    footprintPreview,
    footprintAnchors,
    footprintHandlesWorld,
    selectedHeight,
    templateSaving,
    canSaveTemplate,
    load,
    pick,
    pickGroup,
    setScale,
    setRotation,
    setMirror,
    setSpacing,
    onPointerDown,
    onPointerMove,
    onPointerUp,
    cancel,
    select,
    hitTest,
    updateSelected,
    setSelectedHeight,
    removeSelected,
    beginFootprint,
    addFootprintPoint,
    setFootprintPoint,
    setFootprintHandle,
    insertFootprintPoint,
    removeFootprintPoint,
    smoothFootprint,
    cornerFootprint,
    resetFootprintDraft,
    finishFootprint,
    cancelFootprint,
    clearFootprint,
    fitFootprint,
    saveContourToAsset,
    saveSymbolTemplate,
    scatterArea,
  };
}
