import { onUnmounted, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { getCardTableApi, setCardTableTitle } from '@/modules/Cards/CardTable/init';
import { useCardTableSync } from '@/modules/Cards/CardTable/Composables/useCardTableSync';

/** Загрузка/повтор/отмена стола по tableId с монотонным applyDetail и одним снапшотом. */
export function useCardTablePage(tableId: () => number) {
  const detail = ref<CardTableDetail | null>(null);
  const loading = ref(false);
  const error = ref<string | null>(null);
  let controller: AbortController | null = null;
  let scheduled = false;
  let inFlight = false;
  let requested = false;
  let activePromise: Promise<CardTableDetail | null> | null = null;
  let refreshEpoch = 0;
  let disposed = false;

  function abort(): void {
    controller?.abort();
    controller = null;
  }

  function applyDetail(next: CardTableDetail | null): boolean {
    if (next === null) {
      detail.value = null;

      return true;
    }
    const current = detail.value;
    if (current !== null && next.table.id === current.table.id && next.table.version < current.table.version) {
      return false;
    }
    detail.value = next;
    setCardTableTitle(next.table.id, next.table.name);

    return true;
  }

  function setDetail(next: CardTableDetail): void {
    applyDetail(next);
  }

  async function fetchSnapshot(): Promise<CardTableDetail | null> {
    abort();
    const current = new AbortController();
    controller = current;
    loading.value = true;
    error.value = null;
    try {
      const loaded = await getCardTableApi().getTable(tableId(), current.signal);
      if (current.signal.aborted || disposed) return detail.value;

      return applyDetail(loaded) ? loaded : detail.value;
    } catch (caught) {
      if (current.signal.aborted || disposed) return detail.value;
      error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить стол';

      return detail.value;
    } finally {
      if (controller === current) {
        controller = null;
        loading.value = false;
      }
    }
  }

  async function runRefreshLoop(epoch: number): Promise<CardTableDetail | null> {
    if (epoch !== refreshEpoch) return null;
    scheduled = false;
    inFlight = true;
    let result = detail.value;
    while (epoch === refreshEpoch) {
      requested = false;
      result = await fetchSnapshot();
      if (epoch !== refreshEpoch) return result;
      if (!requested) break;
    }
    inFlight = false;
    activePromise = null;

    return result;
  }

  function requestDetailRefresh(): Promise<CardTableDetail | null> {
    if (disposed) return Promise.resolve(null);
    if (scheduled || inFlight) {
      if (inFlight) requested = true;

      return activePromise ?? Promise.resolve(detail.value);
    }
    scheduled = true;
    const epoch = refreshEpoch;
    activePromise = Promise.resolve().then(() => runRefreshLoop(epoch));

    return activePromise;
  }

  function load(): Promise<CardTableDetail | null> {
    return requestDetailRefresh();
  }

  function resetForTableChange(): void {
    refreshEpoch += 1;
    abort();
    scheduled = false;
    inFlight = false;
    requested = false;
    activePromise = null;
    applyDetail(null);
    error.value = null;
    loading.value = false;
  }

  const sync = useCardTableSync(tableId, detail, requestDetailRefresh);

  watch(
    tableId,
    () => {
      resetForTableChange();
      void requestDetailRefresh();
    },
    { immediate: true },
  );
  onUnmounted(() => {
    disposed = true;
    refreshEpoch += 1;
    abort();
  });

  return {
    detail,
    loading,
    error,
    load,
    setDetail,
    applyDetail,
    requestDetailRefresh,
    syncHealth: sync.health,
    retrySync: sync.retryNow,
    resetSync: sync.resetCursor,
  };
}
