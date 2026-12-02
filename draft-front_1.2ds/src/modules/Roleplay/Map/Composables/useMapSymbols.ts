import { computed, ref } from 'vue';
import type { Ref } from 'vue';
import type { AssetItem } from '@/modules/Library/Asset/Dto/AssetItem';
import type { MapDraftApi } from '@/modules/Roleplay/Map/Composables/useMapDraft';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol, MapSymbolMeta } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapSymbolMirror } from '@/modules/Roleplay/Map/Enum/MapSymbolMirror';
import {
  MAP_SYMBOL_BRUSH,
  MAP_SYMBOL_COLLECTION,
  MAP_SYMBOL_SCALE,
  mapSymbolSizeOf,
} from '@/modules/Roleplay/Map/Constant/Map/MAP_SYMBOL';
import { MAP_CANVAS_CONFIG } from '@/modules/Roleplay/Map/Constant/Canvas/MAP_CANVAS_CONFIG';
import { mapSymbolPainter } from '@/modules/Roleplay/Map/init';
import { stampPointsAlong } from '@/modules/Roleplay/Map/Utils/symbolStamp';
import { clampInt } from '@/modules/Roleplay/Map/Utils/clampInt';
import { getAssetApi } from '@/modules/Library/Asset/init';

/** Зависимости редактора штампов. */
interface MapSymbolsOptions {
  map: Ref<MapDetail | null>;
  draft: MapDraftApi;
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
  const scale = ref(100);
  const rotation = ref(0);
  const mirror = ref<MapSymbolMirror>('none');
  /** Шаг кисти в процентах высоты спрайта. */
  const spacing = ref<number>(MAP_SYMBOL_BRUSH.spacing);
  const selectedId = ref<number | null>(null);
  /** Растёт при движении штампа: холст перерисовывает динамический слой. */
  const tick = ref(0);

  let drag: { id: number; start: MapPoint; x: number; y: number } | null = null;
  const dragId = ref<number | null>(null);
  let stroke = false;
  let lastStamp: MapPoint | null = null;
  let strokeIds: number[] = [];
  let loadToken = 0;

  const selected = computed<MapSymbol | null>(() => {
    const id = selectedId.value;
    if (id === null) return null;

    return params.map.value?.symbols.find((symbol) => symbol.id === id) ?? null;
  });

  /** Перетаскиваемый штамп: динамический слой рисует его поверх статичного. */
  const liveSymbol = computed<MapSymbol | null>(() => (dragId.value === null ? null : selected.value));

  /** Высота спрайта при масштабе 100 %. */
  function sizeOf(item: AssetItem | null): number {
    return mapSymbolSizeOf((item?.meta ?? {}) as MapSymbolMeta);
  }

  /** Границы мира: штамп не должен уезжать за подложку. */
  function worldSize(): { width: number; height: number } {
    const detail = params.map.value;
    const variant = detail?.variants.find((candidate) => candidate.isDefault) ?? detail?.variants[0];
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
      if (armedId !== null) asset.value = items.value.find((item) => item.id === armedId) ?? null;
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

  /** Ставит один отпечаток; null — кисть не вооружена. */
  function stamp(point: MapPoint): number | null {
    const armed = asset.value;
    if (armed === null || armed.filePublicId === null) return null;
    const [x, y] = clampPoint(point);
    const id = params.draft.addSymbol({
      assetId: armed.id,
      assetPublicId: armed.filePublicId,
      assetMeta: (armed.meta ?? {}) as MapSymbolMeta,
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

  /** Нажатие: выбрать существующий штамп или начать мазок. */
  function onPointerDown(point: MapPoint, forceStamp = false): void {
    const hit = forceStamp ? null : mapSymbolPainter.hitTest(params.map.value?.symbols ?? [], point);
    if (hit !== null) {
      selectedId.value = hit.id;
      params.draft.beginHistory();
      drag = { id: hit.id, start: point, x: hit.x, y: hit.y };
      dragId.value = hit.id;

      return;
    }

    if (asset.value === null) {
      error.value = 'Сначала выберите штамп в палитре';

      return;
    }

    selectedId.value = null;
    params.draft.beginHistory();
    stroke = true;
    strokeIds = [];
    lastStamp = point;
    stamp(point);
  }

  /** Движение: перенос выбранного штампа или отпечатки с шагом кисти. */
  function onPointerMove(point: MapPoint): void {
    if (drag !== null) {
      const [x, y] = clampPoint([drag.x + point[0] - drag.start[0], drag.y + point[1] - drag.start[1]]);
      params.draft.updateSymbol(drag.id, { x, y });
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
    error.value = null;
  }

  function select(id: number | null): void {
    selectedId.value = id;
  }

  /** Меняет параметры выбранного штампа. */
  function updateSelected(fields: Partial<Pick<MapSymbol, 'scale' | 'rotation' | 'mirror' | 'x' | 'y'>>): void {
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
  }

  return {
    items,
    loading,
    error,
    asset,
    scale,
    rotation,
    mirror,
    spacing,
    selectedId,
    selected,
    liveSymbol,
    tick,
    load,
    pick,
    setScale,
    setRotation,
    setMirror,
    setSpacing,
    onPointerDown,
    onPointerMove,
    onPointerUp,
    cancel,
    select,
    updateSelected,
    removeSelected,
  };
}
