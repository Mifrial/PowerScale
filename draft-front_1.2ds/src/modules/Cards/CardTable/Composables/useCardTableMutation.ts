import { computed, getCurrentInstance, inject, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { CARD_TABLE_REFRESH_KEY } from '@/modules/Cards/CardTable/Constant/CardTableRefreshKey';

/** Общий обработчик async-мутаций стола с F17, конфликтом версий и повтором. */
export function useCardTableMutation(
  onUpdated: (detail: CardTableDetail) => void,
  refresh?: () => Promise<CardTableDetail | null>,
  currentVersion?: () => number,
) {
  const busy = ref(false);
  const error = ref<string | null>(null);
  const conflict = ref(false);
  const pendingAction = ref<(() => Promise<CardTableDetail>) | null>(null);
  let lastTableId: number | null = null;
  const canRetry = computed(() => pendingAction.value !== null && !conflict.value);
  const injectedRefresh = getCurrentInstance() !== null ? inject(CARD_TABLE_REFRESH_KEY, null) : null;
  const refreshDetail = refresh ?? injectedRefresh ?? undefined;

  if (currentVersion !== undefined) {
    watch(currentVersion, () => {
      pendingAction.value = null;
    });
  }

  async function refreshAfterConflict(tableId: number): Promise<void> {
    try {
      const loaded = refreshDetail !== undefined ? await refreshDetail() : await getCardTableApi().getTable(tableId);
      if (loaded !== null) onUpdated(loaded);
    } catch {
      // Ошибка перечитывания не должна скрывать исходный конфликт.
    }
  }

  async function run(tableId: number, action: () => Promise<CardTableDetail>): Promise<void> {
    if (busy.value) return;
    busy.value = true;
    error.value = null;
    conflict.value = false;
    lastTableId = tableId;
    try {
      const updated = await action();
      pendingAction.value = null;
      onUpdated(updated);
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
    } finally {
      busy.value = false;
    }
  }

  function retry(): void {
    if (lastTableId !== null && pendingAction.value !== null && !conflict.value) {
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
