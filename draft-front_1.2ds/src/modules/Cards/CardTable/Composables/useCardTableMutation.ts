import { computed, getCurrentInstance, inject, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { CARD_TABLE_REFRESH_KEY } from '@/modules/Cards/CardTable/Constant/CardTableRefreshKey';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';

/** Общий обработчик async-мутаций стола с F17, конфликтом версий и повтором. */
export function useCardTableMutation(
  onUpdated: (detail: CardTableDetail) => void,
  refresh?: () => Promise<CardTableDetail | null>,
  currentVersion?: () => number,
  getDetail?: () => CardTableDetail | null,
  isLocked?: () => boolean,
) {
  const busy = ref(false);
  const error = ref<string | null>(null);
  const conflict = ref(false);
  const pendingAction = ref<(() => Promise<CardTableDetail>) | null>(null);
  let lastTableId: number | null = null;
  const canRetry = computed(() => pendingAction.value !== null && !conflict.value);
  const injectedRefresh = getCurrentInstance() !== null ? inject(CARD_TABLE_REFRESH_KEY, null) : null;
  const injectedSwitching = getCurrentInstance() !== null ? inject(CARD_TABLE_SWITCHING_KEY, null) : null;
  const refreshDetail = refresh ?? injectedRefresh ?? undefined;

  function isSwitching(): boolean {
    return injectedSwitching?.value === true || isLocked?.() === true;
  }

  function isForeignSeatResponse(context: CardTableDetail | null, loaded: CardTableDetail): boolean {
    if (context === null || context.table.hotSeat !== true) return false;
    if (loaded.table.hotSeat !== true) return true;
    const expectedSeatId = context.mySeatId;
    if (expectedSeatId === null) return false;
    if (loaded.mySeatId === expectedSeatId) return false;

    return loaded.seats.some((seat) => seat.id === expectedSeatId);
  }

  if (currentVersion !== undefined) {
    watch(currentVersion, () => {
      pendingAction.value = null;
    });
  }

  async function refreshAfterConflict(tableId: number): Promise<void> {
    const context = getDetail?.() ?? null;
    try {
      let loaded: CardTableDetail | null;
      if (refreshDetail !== undefined) {
        loaded = await refreshDetail();
      } else if (context?.table.hotSeat === true) {
        loaded = await getCardTableApi().getTable(tableId, context.mySeatId);
      } else {
        loaded = await getCardTableApi().getTable(tableId);
      }
      if (loaded !== null && !isForeignSeatResponse(context, loaded)) onUpdated(loaded);
    } catch {
      // Ошибка перечитывания не должна скрывать исходный конфликт.
    }
  }

  async function run(
    tableId: number,
    action: () => Promise<CardTableDetail>,
    publish = true,
  ): Promise<CardTableDetail | null> {
    if (busy.value || isSwitching()) return null;
    busy.value = true;
    error.value = null;
    conflict.value = false;
    lastTableId = tableId;
    try {
      const updated = await action();
      pendingAction.value = null;
      if (publish) onUpdated(updated);

      return updated;
    } catch (caught) {
      const failure = cardTableCommandService.describeFailure(caught);
      error.value = failure.message;
      conflict.value = failure.shouldReload;
      if (failure.shouldReload) {
        pendingAction.value = null;
        await refreshAfterConflict(tableId);
      } else {
        pendingAction.value = action;
      }

      return null;
    } finally {
      busy.value = false;
    }
  }

  function retry(): void {
    if (lastTableId !== null && pendingAction.value !== null && !conflict.value && !isSwitching()) {
      const action = pendingAction.value;
      void run(lastTableId, action);
    }
  }

  function clearError(): void {
    error.value = null;
    conflict.value = false;
    pendingAction.value = null;
  }

  return { busy, error, conflict, canRetry, run, retry, clearError };
}
