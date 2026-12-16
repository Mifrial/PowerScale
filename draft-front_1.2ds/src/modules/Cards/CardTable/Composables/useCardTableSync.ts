import { getCurrentScope, onScopeDispose, ref, watch } from 'vue';
import type { Ref } from 'vue';
import type { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSyncFrame } from '@/modules/Cards/CardTable/Dto/Sync/CardTableSyncFrame';
import type { CardTableSyncHealth } from '@/modules/Cards/CardTable/Dto/Sync/CardTableSyncHealth';
import { getCardTableRealtimePort } from '@/modules/Cards/CardTable/init';

const MEMBER_ACCESS = ['host', 'seat', 'reserved'];

/** Связка SSE-порта со страницей: кадр просит снапшот, ошибки дают health. */
export function useCardTableSync(
  tableId: () => number,
  detail: Ref<CardTableDetail | null>,
  requestDetailRefresh: () => Promise<CardTableDetail | null>,
) {
  const health = ref<CardTableSyncHealth>({ status: 'stopped', lastError: null });
  let stopSubscription: (() => void) | null = null;
  let subscribedTableId: number | null = null;

  function setHealth(status: CardTableSyncHealth['status'], lastError: string | null = null): void {
    health.value = { status, lastError };
  }

  function onOpen(): void {
    setHealth('ok', null);
  }

  function onFrame(frame: CardTableSyncFrame): void {
    setHealth('ok', null);
    const current = detail.value;
    if (current === null || current.table.id !== tableId()) return;
    if (frame.version <= current.table.version) return;
    void requestDetailRefresh();
  }

  function onError(error: ActionFailure): void {
    if (error.code === 'CARD_NOT_FOUND' || error.code === 'CARD_TABLE_DENIED') {
      setHealth('offline', error.message);
      void requestDetailRefresh();

      return;
    }
    if (error.code === 'INVALID_PARAMS') {
      setHealth('offline', error.message);

      return;
    }
    setHealth('retrying', error.message);
  }

  function stop(markStopped: boolean): void {
    stopSubscription?.();
    stopSubscription = null;
    subscribedTableId = null;
    if (markStopped) setHealth('stopped', null);
  }

  function start(id: number): void {
    stop(false);
    const port = getCardTableRealtimePort();
    setHealth('connecting', null);
    port.resetCursor();
    subscribedTableId = id;
    stopSubscription = port.subscribe(id, onFrame, onError, onOpen);
  }

  watch(
    [() => tableId(), () => detail.value?.table.id ?? null, () => detail.value?.access ?? null],
    ([id, detailTableId, access]) => {
      const isParticipant = detailTableId === id && access !== null && MEMBER_ACCESS.includes(access);
      if (isParticipant) {
        if (subscribedTableId !== id || stopSubscription === null) start(id);

        return;
      }
      if (stopSubscription !== null) {
        stop(health.value.status !== 'offline');
      } else if (detailTableId !== null && detailTableId !== id) {
        setHealth('stopped', null);
      }
    },
    { immediate: true },
  );

  function retryNow(): void {
    if (subscribedTableId === null) return;
    setHealth('connecting', null);
    getCardTableRealtimePort().retryNow();
  }

  function resetCursor(): void {
    if (subscribedTableId === null) return;
    setHealth('connecting', null);
    getCardTableRealtimePort().resetCursor();
  }

  if (getCurrentScope() !== undefined) {
    onScopeDispose(() => {
      stop(true);
    });
  }

  return { health, retryNow, resetCursor };
}
