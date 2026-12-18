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
  const activeSeatId = ref<number | null>(null);
  const switching = ref(false);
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

  function canApplyDetail(next: CardTableDetail | null, desiredActiveSeat: number | null): boolean {
    if (next === null) return true;
    const current = detail.value;
    if (current !== null && next.table.id === current.table.id && next.table.version < current.table.version) {
      return false;
    }
    if (next.table.hotSeat === true && desiredActiveSeat !== null && next.mySeatId !== desiredActiveSeat) {
      const activeExists = next.seats.some((seat) => seat.id === desiredActiveSeat);
      if (activeExists) return false;
    }

    return true;
  }

  function commitDetail(next: CardTableDetail | null, desiredActiveSeat?: number | null): boolean {
    if (next === null) {
      detail.value = null;

      return true;
    }
    const targetActiveSeat = desiredActiveSeat === undefined ? activeSeatId.value : desiredActiveSeat;
    if (!canApplyDetail(next, targetActiveSeat)) return false;
    detail.value = next;
    setCardTableTitle(next.table.id, next.table.name);
    if (desiredActiveSeat !== undefined && activeSeatId.value !== desiredActiveSeat) {
      activeSeatId.value = desiredActiveSeat;
    }

    return true;
  }

  function applyDetail(next: CardTableDetail | null): boolean {
    if (next === null) {
      detail.value = null;

      return true;
    }

    return commitDetail(next, undefined);
  }

  function resolveNextActiveSeat(loaded: CardTableDetail, currentActiveSeat: number | null): number | null {
    if (!loaded.table.hotSeat) return null;
    if (loaded.access !== 'host') return currentActiveSeat;
    if (currentActiveSeat !== null) {
      if (loaded.mySeatId === currentActiveSeat) return currentActiveSeat;
      if (loaded.seats.some((seat) => seat.id === currentActiveSeat)) return currentActiveSeat;
    }

    return loaded.mySeatId ?? loaded.seats.find((seat) => seat.position === 1)?.id ?? null;
  }

  function setDetail(next: CardTableDetail): void {
    const isHotSeat = next.table.hotSeat || detail.value?.table.hotSeat === true;
    if (!isHotSeat) {
      applyDetail(next);

      return;
    }
    const currentActive = activeSeatId.value;
    if (currentActive !== null && next.mySeatId !== currentActive) {
      const activeExists = next.seats.some((seat) => seat.id === currentActive);
      if (activeExists) {
        void requestDetailRefresh();

        return;
      }
    }
    const desiredActive =
      currentActive === null || next.mySeatId !== currentActive
        ? (next.mySeatId ?? next.seats.find((seat) => seat.position === 1)?.id ?? null)
        : currentActive;
    commitDetail(next, desiredActive);
  }

  function canFallbackSeat(requestedSeatId: number | null, caught: unknown): boolean {
    if (requestedSeatId === null) return false;
    if (detail.value?.table.hotSeat !== true) return false;
    if (!(caught instanceof ActionFailure)) return false;

    return caught.code === 'CARD_NOT_FOUND' || caught.code === 'CARD_TABLE_DENIED';
  }

  async function fetchSnapshot(epoch: number): Promise<CardTableDetail | null> {
    abort();
    const current = new AbortController();
    controller = current;
    const requestTableId = tableId();
    const requestedSeatId = activeSeatId.value;
    const isCurrent = (): boolean =>
      !current.signal.aborted && !disposed && epoch === refreshEpoch && requestTableId === tableId();
    loading.value = true;
    error.value = null;
    try {
      const loaded = await getCardTableApi().getTable(requestTableId, requestedSeatId, current.signal);
      if (!isCurrent() || activeSeatId.value !== requestedSeatId) return detail.value;
      const desiredActive = resolveNextActiveSeat(loaded, activeSeatId.value);
      if (!commitDetail(loaded, desiredActive)) return detail.value;

      return loaded;
    } catch (caught) {
      if (!isCurrent() || activeSeatId.value !== requestedSeatId) return detail.value;
      if (canFallbackSeat(requestedSeatId, caught)) {
        try {
          const loaded = await getCardTableApi().getTable(requestTableId, null, current.signal);
          if (!isCurrent() || activeSeatId.value !== requestedSeatId) return detail.value;
          const desiredActive = resolveNextActiveSeat(loaded, null);
          if (!commitDetail(loaded, desiredActive)) return detail.value;

          return loaded;
        } catch (fallbackCaught) {
          if (!isCurrent()) return detail.value;
          if (activeSeatId.value === requestedSeatId) activeSeatId.value = null;
          error.value = fallbackCaught instanceof ActionFailure ? fallbackCaught.message : 'Не удалось загрузить стол';

          return detail.value;
        }
      }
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
    if (epoch !== refreshEpoch) return detail.value;
    scheduled = false;
    inFlight = true;
    let result = detail.value;
    try {
      while (epoch === refreshEpoch) {
        requested = false;
        result = await fetchSnapshot(epoch);
        if (epoch !== refreshEpoch) return result;
        if (!requested) break;
      }
    } finally {
      if (epoch === refreshEpoch) {
        inFlight = false;
        activePromise = null;
        switching.value = false;
      }
    }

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

  function cancelActiveRefresh(): void {
    refreshEpoch += 1;
    abort();
    scheduled = false;
    inFlight = false;
    requested = false;
    activePromise = null;
  }

  function resetForTableChange(): void {
    cancelActiveRefresh();
    activeSeatId.value = null;
    switching.value = false;
    applyDetail(null);
    error.value = null;
    loading.value = false;
  }

  function setActiveSeat(seatId: number | null): void {
    if (disposed || activeSeatId.value === seatId) return;
    cancelActiveRefresh();
    activeSeatId.value = seatId;
    error.value = null;
    switching.value = true;
    void requestDetailRefresh();
  }

  const sync = useCardTableSync(tableId, activeSeatId, detail, requestDetailRefresh);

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
    activeSeatId,
    switching,
    setActiveSeat,
    load,
    setDetail,
    applyDetail,
    requestDetailRefresh,
    syncHealth: sync.health,
    retrySync: sync.retryNow,
    resetSync: sync.resetCursor,
  };
}
