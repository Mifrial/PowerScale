import { computed, ref } from 'vue';
import type { Ref } from 'vue';
import { getActivePinia } from 'pinia';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import { useUserStore } from '@/modules/Core/User/init';
import type { MapDraftApi } from '@/modules/Roleplay/Map/Composables/useMapDraft';
import type { MapArea } from '@/modules/Roleplay/Map/Dto/MapArea';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol, MapSymbolMeta, MapSymbolZone } from '@/modules/Roleplay/Map/Dto/MapSymbol';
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
import { stampPointsAlong } from '@/modules/Roleplay/Map/Utils/symbolStamp';
import { pickBrushVariant } from '@/modules/Roleplay/Map/Utils/pickBrushVariant';
import { clampInt } from '@/modules/Roleplay/Map/Utils/clampInt';
import { getAssetApi } from '@/modules/Library/Asset/init';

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
  /** Какая зона редактируется: основание или передний план. */
  const footprintZone = ref<MapSymbolZone>('base');
  const footprintSymbolId = ref<number | null>(null);
  const footprintDraft = ref<MapPoint[] | null>(null);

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

    return points.map((point) => symbolLocalToWorld(symbol, point));
  });

  /** Высота спрайта при масштабе 100 %. */
  function sizeOf(item: AssetItem | null): number {
    return mapSymbolSizeOf((item?.meta ?? {}) as MapSymbolMeta);
  }

  /** Контур из меты ассета: только массив из трёх и более конечных пар. */
  function metaContour(value: unknown): MapPoint[] | null {
    if (!Array.isArray(value) || value.length < 3) return null;
    const points: MapPoint[] = [];
    for (const entry of value as unknown[]) {
      if (!Array.isArray(entry) || entry.length < 2) return null;
      const [rawX, rawY] = entry as unknown[];
      const x = Number(rawX);
      const y = Number(rawY);
      if (!Number.isFinite(x) || !Number.isFinite(y)) return null;
      points.push([x, y]);
    }

    return points;
  }

  /** Контуры-шаблоны ассета: новый штамп наследует их при постановке. */
  function symbolDefaults(meta: MapSymbolMeta | null | undefined): Pick<MapSymbol, 'footprint' | 'front'> {
    const source = meta ?? {};

    return {
      footprint: metaContour(source.footprint),
      front: metaContour(source.front),
    };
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

  /** Начинает редактирование контура: существующий контур загружается в черновик. */
  function beginFootprint(zone: MapSymbolZone = 'base'): void {
    const symbol = selected.value;
    if (symbol === null) return;
    const source = zone === 'front' ? symbol.front : symbol.footprint;
    footprintSymbolId.value = symbol.id;
    footprintZone.value = zone;
    footprintDraft.value = (source ?? []).map((point) => [point[0], point[1]] as MapPoint);
    footprintEditing.value = true;
    params.draft.revision.value += 1;
  }

  /** Добавляет точку контура по мировой точке. */
  function addFootprintPoint(point: MapPoint): void {
    const symbol = selected.value;
    if (!footprintEditing.value || symbol === null || symbol.id !== footprintSymbolId.value) return;
    footprintDraft.value = [...(footprintDraft.value ?? []), footprintLocal(symbol, point)];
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

  /** Вставляет вершину в ребро после точки `index`. */
  function insertFootprintPoint(index: number, point: MapPoint): void {
    const symbol = selected.value;
    const points = footprintDraft.value;
    if (!footprintEditing.value || symbol === null || symbol.id !== footprintSymbolId.value || points === null) return;
    if (index < 0 || index >= points.length) return;
    const next = [...points];
    next.splice(index + 1, 0, footprintLocal(symbol, point));
    footprintDraft.value = next;
    params.draft.revision.value += 1;
  }

  /** Удаляет вершину, если в контуре останется хотя бы три точки. */
  function removeFootprintPoint(index: number): void {
    const points = footprintDraft.value;
    if (!footprintEditing.value || points === null || points.length <= 3) return;
    if (index < 0 || index >= points.length) return;
    footprintDraft.value = points.filter((_, position) => position !== index);
    params.draft.revision.value += 1;
  }

  /** Завершает контур: меньше трёх точек не сохраняем. */
  function finishFootprint(): void {
    const symbol = selected.value;
    const points = footprintDraft.value;
    if (symbol !== null && points !== null && points.length >= 3) {
      params.draft.updateSymbol(symbol.id, footprintZone.value === 'front' ? { front: points } : { footprint: points });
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
    footprintSymbolId.value = null;
    footprintZone.value = 'base';
  }

  /** Убирает контур у выбранного штампа. */
  function clearFootprint(zone: MapSymbolZone = 'base'): void {
    if (selected.value === null) return;
    updateSelected(zone === 'front' ? { front: null } : { footprint: null });
  }

  /**
   * Копирует контур выбранного штампа в шаблон его ассета.
   *
   * Шаблон — данные потребителя в `asset_item.meta`: новые штампы этого
   * спрайта получат контур сразу при постановке. Это запись библиотеки, а не
   * карты, поэтому в историю карты она не попадает.
   *
   * @param zone Какой контур запоминаем.
   *
   * @returns true, если шаблон сохранён.
   */
  async function saveContourToAsset(zone: MapSymbolZone = 'base'): Promise<boolean> {
    const symbol = selected.value;
    if (symbol === null) return false;
    const contour = zone === 'front' ? symbol.front : symbol.footprint;
    if (contour === null || contour === undefined || contour.length < 3) {
      error.value = 'Контур ещё не нарисован';

      return false;
    }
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
      const meta = {
        ...(item.meta ?? {}),
        ...(zone === 'front' ? { front: contour } : { footprint: contour }),
      };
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

  /** Мировая точка → локальная точка контура с округлением до 0.1 px. */
  function footprintLocal(symbol: MapSymbol, point: MapPoint): MapPoint {
    const local = symbolWorldToLocal(symbol, point);

    return [Math.round(local[0] * 10) / 10, Math.round(local[1] * 10) / 10];
  }

  /** Меняет параметры выбранного штампа. */
  function updateSelected(
    fields: Partial<Pick<MapSymbol, 'scale' | 'rotation' | 'mirror' | 'x' | 'y' | 'footprint' | 'front'>>,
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
    insertFootprintPoint,
    removeFootprintPoint,
    finishFootprint,
    cancelFootprint,
    clearFootprint,
    saveContourToAsset,
    scatterArea,
  };
}
