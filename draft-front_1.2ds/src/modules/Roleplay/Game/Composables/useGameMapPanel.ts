import { computed, onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue';
import type { GameWorldMap } from '@/modules/Roleplay/Game/Dto/GameWorldMap';
import type { GameWorldMapList } from '@/modules/Roleplay/Game/Dto/GameWorldMapList';
import { getGameMapApi, getGameRealtimePort } from '@/modules/Roleplay/Game/init';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapHit } from '@/modules/Roleplay/Map/Dto/MapHit';
import type { MapVariant } from '@/modules/Roleplay/Map/Dto/MapVariant';

/**
 * Панель карты в игровой сессии: список набора, текущая карта, эпоха и место.
 *
 * Смена текущей карты в карточке игры обновляет только список: уже открытую
 * карту игрока не телепортируем, новый вход загрузит новую текущую.
 */
export function useGameMapPanel(gameId: Ref<number>, active: Ref<boolean>) {
  const maps = ref<GameWorldMap[]>([]);
  const canManage = ref(false);
  const loading = ref(false);
  const error = ref<string | null>(null);
  const detail = ref<MapDetail | null>(null);
  const viewingId = ref<number | null>(null);
  const variantId = ref<number | null>(null);
  const selected = ref<MapHit | null>(null);

  let stopRealtime: (() => void) | null = null;

  const viewing = computed<GameWorldMap | null>(
    () => maps.value.find((row) => row.id === viewingId.value) ?? null,
  );
  const current = computed<GameWorldMap | null>(
    () => maps.value.find((row) => row.isCurrent && row.visibility === 'all') ?? null,
  );
  const variant = computed<MapVariant | null>(
    () => detail.value?.variants.find((candidate) => candidate.id === variantId.value) ?? null,
  );

  watch(
    active,
    (value) => {
      if (value) void bootstrap();
    },
    { immediate: true },
  );

  async function bootstrap(): Promise<void> {
    if (maps.value.length === 0 && !loading.value) await loadList();
    await ensureViewed();
  }

  watch(gameId, () => {
    maps.value = [];
    detail.value = null;
    viewingId.value = null;
    variantId.value = null;
    selected.value = null;
    if (active.value) void bootstrap();
  });

  onMounted(() => {
    stopRealtime = getGameRealtimePort().subscribe(gameId.value, (event) => {
      if (event.source !== 'map' || !active.value) return;
      void reloadAfterMapChange();
    });
  });

  onBeforeUnmount(() => {
    stopRealtime?.();
    stopRealtime = null;
  });

  async function loadList(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      apply(await getGameMapApi().list(gameId.value));
    } catch (exception) {
      error.value = messageOf(exception);
    } finally {
      loading.value = false;
    }
  }

  /** Список после SSE: открытая карта остаётся, если она ещё доступна. */
  async function reloadAfterMapChange(): Promise<void> {
    try {
      apply(await getGameMapApi().list(gameId.value));
    } catch {
      return;
    }
    const stillVisible = maps.value.some((row) => row.id === viewingId.value);
    if (!stillVisible) {
      const fallback = current.value ?? maps.value[0] ?? null;
      if (fallback !== null) await open(fallback.id);
    }
  }

  function apply(list: GameWorldMapList): void {
    maps.value = list.maps;
    canManage.value = list.canManage;
  }

  async function open(rowId: number): Promise<void> {
    viewingId.value = rowId;
    selected.value = null;
    error.value = null;
    try {
      const loaded = await getGameMapApi().get(gameId.value, rowId);
      detail.value = loaded.map;
      const preferred =
        loaded.map.variants.find((candidate) => candidate.isDefault) ?? loaded.map.variants[0] ?? null;
      variantId.value = preferred?.id ?? null;
    } catch (exception) {
      detail.value = null;
      error.value = messageOf(exception);
    }
  }

  /** Открывает карту набора по авторскому id (переход по ссылке). */
  async function openByMapId(mapId: number): Promise<void> {
    const row = maps.value.find((candidate) => candidate.mapId === mapId);
    if (row === undefined) {
      error.value = 'Эта карта не входит в игру';

      return;
    }
    await open(row.id);
  }

  /** Возвращает к текущей карте игры или к первой доступной. */
  async function returnToCurrent(): Promise<void> {
    const target = current.value ?? maps.value[0] ?? null;
    if (target !== null) await open(target.id);
  }

  function selectVariant(nextVariantId: number): void {
    variantId.value = nextVariantId;
    selected.value = null;
  }

  function messageOf(exception: unknown): string {
    return exception instanceof Error ? exception.message : 'Не удалось загрузить карту игры';
  }

  /** Первый показ панели: текущая карта или первая доступная. */
  async function ensureViewed(): Promise<void> {
    if (viewingId.value !== null || maps.value.length === 0) return;
    await returnToCurrent();
  }

  return {
    maps,
    canManage,
    loading,
    error,
    detail,
    viewing,
    current,
    variantId,
    variant,
    selected,
    loadList,
    open,
    openByMapId,
    returnToCurrent,
    selectVariant,
    ensureViewed,
  };
}
