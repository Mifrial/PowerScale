<script setup lang="ts">
import { computed, inject, onBeforeUnmount, provide, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { useCurrentUser, useUserCatalog, displayName } from '@/modules/Core/User/init';
import { useFullscreen } from '@/modules/Core/UI/Composables/useFullscreen';
import NoticeSnackbar from '@/modules/Core/UI/Component/NoticeSnackbar.vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSyncHealth } from '@/modules/Cards/CardTable/Dto/Sync/CardTableSyncHealth';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableSetupService } from '@/modules/Cards/CardTable/Service/Instance/cardTableSetupService';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { cardTableChatNavigationService } from '@/modules/Cards/CardTable/Service/Instance/cardTableChatNavigationService';
import { CARD_TABLE_CHAT_LABELS } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_LABELS';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';
import { CARD_TABLE_SESSION_ROOT_CLASS } from '@/modules/Cards/CardTable/Constant/CardTableSessionRootClass';
import CardTablePrepareView from '@/modules/Cards/CardTable/Component/Prepare/CardTablePrepareView.vue';
import CardTableBoard from '@/modules/Cards/CardTable/Component/Board/CardTableBoard.vue';
import CardTableChatPanel from '@/modules/Cards/CardTable/Component/Chat/CardTableChatPanel.vue';
import CardTableEditDialog from '@/modules/Cards/CardTable/Component/Shell/CardTableEditDialog.vue';
import CardTableJournalNotifier from '@/modules/Cards/CardTable/Component/Shell/CardTableJournalNotifier.vue';
import CardTableSeatSwitcher from '@/modules/Cards/CardTable/Component/Shell/CardTableSeatSwitcher.vue';
import CardTableTurnPicker from '@/modules/Cards/CardTable/Component/Board/CardTableTurnPicker.vue';

const props = defineProps<{
  detail: CardTableDetail;
  activeSeatId?: number | null;
  switching?: boolean;
  syncHealth?: CardTableSyncHealth;
}>();
const emit = defineEmits<{
  updated: [detail: CardTableDetail];
  refresh: [];
  back: [];
  retrySync: [];
  reconnectSync: [];
  'select-seat': [seatId: number];
}>();

const { currentUser, isGuest } = useCurrentUser();
const router = useRouter();
const editOpen = ref(false);
const deleting = ref(false);
const turnOpen = ref(false);
const finishOpen = ref(false);
const chatOpen = ref(false);
const detail = computed(() => props.detail);
const isPlayMode = computed(() => detail.value.table.status !== 'preparing');
const canOpenChat = computed(
  () => !isGuest.value && (detail.value.access === 'host' || detail.value.access === 'seat'),
);
const pageSwitching = inject(CARD_TABLE_SWITCHING_KEY, null);
const isSwitching = computed(() => props.switching === true || pageSwitching?.value === true);
provide(CARD_TABLE_SWITCHING_KEY, isSwitching);
watch(isSwitching, (value) => {
  if (value) editOpen.value = false;
});
const mutation = useCardTableMutation(
  (next) => emit('updated', next),
  undefined,
  () => props.detail.table.version,
  () => props.detail,
  () => isSwitching.value,
);
const canManage = computed(() => cardTableViewService.canManage(detail.value, currentUser.value?.id));
const canFinish = computed(() => cardTableViewService.canFinish(detail.value, currentUser.value?.id));
const readiness = computed(() => cardTableSetupService.isTableReady(detail.value, currentUser.value?.id));
const typeLabel = computed(() =>
  cardTablePresentationService.getTypeLabelFromManifest(detail.value.manifest, detail.value.table),
);
const userCatalog = useUserCatalog();
const seatUserIds = computed(() => [
  ...new Set(detail.value.seats.flatMap((seat) => (seat.userId === null ? [] : [seat.userId]))),
]);
watch(
  seatUserIds,
  (ids) => {
    if (ids.length > 0) void userCatalog.ensureUsers(ids);
  },
  { immediate: true },
);
function getSeatUserName(seat: CardTableDetail['seats'][number]): string | null {
  if (seat.userId === null) return null;
  const user = userCatalog.users.value.find((entry) => entry.id === seat.userId);

  return user ? displayName(user.name, user.surname, user.login) || null : null;
}
const turnLabel = computed(() => cardTablePresentationService.getTurnBoardLabel(detail.value, getSeatUserName));
const turnTargets = computed(() => cardTableViewService.getTurnTargets(detail.value, currentUser.value?.id));
const canPassTurn = computed(
  () =>
    detail.value.table.status === 'running' &&
    cardTableViewService.canSetTurn(detail.value, currentUser.value?.id) &&
    turnTargets.value.length > 0,
);
const syncLabel = computed(() => {
  const status = props.syncHealth?.status ?? 'stopped';
  if (status === 'ok') return 'Синхронизация активна';
  if (status === 'connecting') return 'Подключение…';
  if (status === 'retrying') return 'Повтор подключения…';
  if (status === 'offline') return 'Синхронизация остановлена';

  return '';
});
const syncErrorVisible = computed(
  () => props.syncHealth?.status === 'retrying' || props.syncHealth?.status === 'offline',
);
const syncNoticeDismissed = ref(false);
watch(
  () => props.syncHealth?.status,
  () => {
    syncNoticeDismissed.value = false;
  },
);
const syncNoticeOpen = computed({
  get: () => syncErrorVisible.value && !syncNoticeDismissed.value,
  set: (value: boolean) => {
    if (!value) syncNoticeDismissed.value = true;
  },
});

const { full: isFullscreen, toggle: toggleFullscreen } = useFullscreen(() => document.documentElement);

function applyRootClass(active: boolean): void {
  if (typeof document === 'undefined') return;
  document.documentElement.classList.toggle(CARD_TABLE_SESSION_ROOT_CLASS, active);
}

watch(isPlayMode, (active) => applyRootClass(active), { immediate: true });
onBeforeUnmount(() => applyRootClass(false));

function rename(name: string): void {
  editOpen.value = false;
  if (isSwitching.value) return;
  void mutation.run(detail.value.table.id, () =>
    getCardTableApi().updateTable(cardTableCommandService.buildUpdateRequest(detail.value, name)),
  );
}

function startTable(): void {
  if (isSwitching.value) return;
  void mutation.run(detail.value.table.id, () =>
    getCardTableApi().startTable(cardTableCommandService.buildStartRequest(detail.value)),
  );
}

function onTurnSelected(seatId: number): void {
  if (isSwitching.value) return;
  void mutation.run(detail.value.table.id, () =>
    getCardTableApi().setTurn(cardTableCommandService.buildTurnRequest(detail.value, seatId)),
  );
}

function passTurn(): void {
  if (isSwitching.value || mutation.busy.value) return;
  void mutation.run(detail.value.table.id, () =>
    getCardTableApi().setTurn(cardTableCommandService.buildPassTurnRequest(detail.value)),
  );
}

function finishTable(): void {
  if (isSwitching.value) return;
  finishOpen.value = false;
  void mutation.run(detail.value.table.id, () =>
    getCardTableApi().finishTable(cardTableCommandService.buildFinishRequest(detail.value)),
  );
}

function cancelTable(): void {
  if (isSwitching.value) return;
  if (!window.confirm('Отменить и удалить стол?')) return;
  deleting.value = true;
  mutation.clearError();
  void getCardTableApi()
    .deleteTable({ id: detail.value.table.id, expectedVersion: detail.value.table.version })
    .then(() => emit('back'))
    .catch((caught: unknown) => {
      mutation.error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось удалить стол';
    })
    .finally(() => {
      deleting.value = false;
    });
}

function onChatOpenEntity(ref: string): void {
  const target = cardTableChatNavigationService.parseEntityRef(ref);
  if (target === null) return;
  if (target.tableId !== detail.value.table.id) {
    void router.push({ name: 'CardTable', params: { tableId: target.tableId } });

    return;
  }
  if (target.cardId === undefined) return;
  if (cardTableChatNavigationService.findVisibleCard(detail.value, target.cardId) === null) return;
  if (typeof document === 'undefined') return;
  const element = document.querySelector(`[data-card-id="${target.cardId}"]`);
  if (element instanceof HTMLElement) element.scrollIntoView({ block: 'center', behavior: 'smooth' });
}
</script>

<template>
  <v-main class="card-table-shell" :class="{ 'card-table-shell--play': isPlayMode }">
    <NoticeSnackbar
      v-if="syncNoticeOpen"
      v-model="syncNoticeOpen"
      :text="props.syncHealth?.lastError ?? syncLabel"
      :color="props.syncHealth?.status === 'offline' ? 'error' : 'warning'"
      :timeout="-1"
    >
      <template #actions>
        <v-btn v-if="props.syncHealth?.status === 'retrying'" size="small" variant="text" @click="emit('retrySync')">
          Повторить связь
        </v-btn>
        <v-btn v-else size="small" variant="text" @click="emit('reconnectSync')">Переподключить</v-btn>
      </template>
    </NoticeSnackbar>
    <CardTableJournalNotifier
      v-if="canOpenChat && isPlayMode"
      :chat-id="detail.table.chatId"
      :paused="chatOpen"
      @open="chatOpen = true"
    />
    <div class="card-table-shell__header d-flex flex-wrap align-center ga-2 pa-3 border-b">
      <v-btn icon="mdi-arrow-left" variant="text" size="small" title="К списку столов" @click="emit('back')" />
      <div v-if="!isPlayMode">
        <div class="text-h6">{{ detail.table.name }}</div>
        <div class="text-caption text-medium-emphasis">
          {{ typeLabel }} · {{ cardTablePresentationService.getStatusLabel(detail.table.status) }} · версия
          {{ detail.table.version }}
        </div>
      </div>
      <v-chip v-if="detail.table.hotSeat && !isPlayMode" size="small" color="deep-purple" variant="tonal">
        {{ cardTablePresentationService.getHotSeatLabel() }}
      </v-chip>
      <v-chip v-if="!isPlayMode" size="small" variant="tonal">
        {{ cardTablePresentationService.getRelationLabel(detail.access) }}
      </v-chip>
      <CardTableSeatSwitcher
        :detail="detail"
        :active-seat-id="props.activeSeatId"
        :switching="isSwitching"
        @select="emit('select-seat', $event)"
      />
      <v-chip v-if="detail.table.status === 'running'" size="small" color="primary" variant="tonal">
        {{ turnLabel }}
      </v-chip>
      <v-chip v-if="detail.table.status === 'finished'" size="small" color="grey"> Завершённый стол (архив) </v-chip>
      <v-chip v-if="syncErrorVisible" size="small" color="error" variant="tonal"> Нет соединения </v-chip>
      <v-spacer />
      <template v-if="detail.table.status === 'preparing' && canManage">
        <v-btn size="small" variant="tonal" :disabled="mutation.busy.value || isSwitching" @click="editOpen = true">
          Переименовать
        </v-btn>
        <v-btn
          size="small"
          color="primary"
          :disabled="isSwitching || mutation.busy.value || deleting || !readiness.ready"
          :loading="mutation.busy.value"
          :title="readiness.reasons.join('; ')"
          @click="startTable"
        >
          Запустить стол
        </v-btn>
        <v-btn
          size="small"
          color="error"
          variant="text"
          :disabled="isSwitching || mutation.busy.value || deleting"
          @click="cancelTable"
        >
          Отменить стол
        </v-btn>
      </template>
      <template v-if="canPassTurn">
        <v-btn
          size="small"
          color="primary"
          variant="tonal"
          prepend-icon="mdi-skip-next"
          :disabled="isSwitching || mutation.busy.value"
          @click="passTurn"
        >
          Передать ход
        </v-btn>
        <v-menu location="bottom end">
          <template #activator="{ props: turnMenuProps }">
            <v-btn
              v-bind="turnMenuProps"
              icon="mdi-dots-vertical"
              size="small"
              variant="text"
              title="Другой ход"
              aria-label="Другой ход"
              :disabled="isSwitching || mutation.busy.value"
            />
          </template>
          <v-list density="compact" class="card-table-shell__turn-menu">
            <v-list-item
              prepend-icon="mdi-account-arrow-right-outline"
              title="Передать ход другому…"
              @click="turnOpen = true"
            />
          </v-list>
        </v-menu>
      </template>
      <span v-if="isPlayMode" id="card-table-topbar-actions" class="card-table-shell__topbar-actions" />
      <v-btn
        v-if="canOpenChat"
        icon="mdi-forum"
        size="small"
        variant="text"
        class="card-table-chat-button"
        :title="CARD_TABLE_CHAT_LABELS.panelTitle"
        :aria-label="CARD_TABLE_CHAT_LABELS.panelTitle"
        @click="chatOpen = !chatOpen"
      />
      <v-btn
        v-if="detail.table.status === 'running' && canFinish"
        icon="mdi-flag-checkered"
        size="small"
        variant="text"
        color="error"
        title="Завершить стол"
        aria-label="Завершить стол"
        :disabled="isSwitching || mutation.busy.value || deleting"
        @click="finishOpen = true"
      />
      <v-btn
        v-if="isPlayMode"
        :icon="isFullscreen ? 'mdi-fullscreen-exit' : 'mdi-fullscreen'"
        size="small"
        variant="text"
        :title="isFullscreen ? 'Выйти из полноэкранного режима' : 'На весь экран'"
        :aria-label="isFullscreen ? 'Выйти из полноэкранного режима' : 'На весь экран'"
        @click="toggleFullscreen"
      />
    </div>

    <v-alert v-if="mutation.error.value && detail.table.status === 'preparing'" type="error" class="ma-3">
      {{ mutation.error.value }}
      <template #append>
        <v-btn v-if="mutation.conflict.value" size="small" variant="tonal" @click="emit('refresh')"> Обновить </v-btn>
        <v-btn
          v-else-if="mutation.canRetry.value"
          size="small"
          variant="tonal"
          :disabled="mutation.busy.value || isSwitching"
          @click="mutation.retry"
        >
          Повторить
        </v-btn>
      </template>
    </v-alert>

    <v-alert
      v-if="detail.table.status === 'preparing' && canManage && readiness.reasons.length > 0"
      type="info"
      variant="tonal"
      density="compact"
      class="ma-3"
    >
      Для старта: {{ readiness.reasons.join('; ') }}
    </v-alert>

    <div class="card-table-shell__body">
      <div class="card-table-shell__main">
        <div v-if="isSwitching" class="card-table-shell__switching" aria-busy="true">
          <v-progress-circular indeterminate color="primary" size="20" width="2" />
          <span>Переключение…</span>
        </div>
        <div class="card-table-shell__content" :inert="isSwitching || undefined">
          <CardTablePrepareView
            v-if="detail.table.status === 'preparing'"
            :detail="detail"
            :current-user-id="currentUser?.id ?? null"
            @updated="emit('updated', $event)"
          />
          <CardTableBoard
            v-else
            :detail="detail"
            :current-user-id="currentUser?.id ?? null"
            @updated="emit('updated', $event)"
          />
        </div>
      </div>
      <aside v-if="chatOpen && canOpenChat" class="card-table-shell__chat">
        <v-btn
          class="card-table-shell__chat-close"
          icon="mdi-close"
          size="x-small"
          variant="text"
          title="Закрыть журнал"
          aria-label="Закрыть журнал"
          @click="chatOpen = false"
        />
        <CardTableChatPanel
          :detail="detail"
          :readonly="detail.table.status === 'finished'"
          :open-entity="onChatOpenEntity"
          @refresh="emit('refresh')"
        />
      </aside>
    </div>

    <CardTableEditDialog v-model="editOpen" :name="detail.table.name" :disabled="isSwitching" @save="rename" />
    <CardTableTurnPicker
      :model-value="turnOpen"
      :targets="turnTargets"
      @update:model-value="turnOpen = $event"
      @select="onTurnSelected"
    />
    <v-dialog v-if="finishOpen" v-model="finishOpen" max-width="420">
      <v-card class="card-table-shell__dialog">
        <v-card-title>Завершить стол?</v-card-title>
        <v-card-text>
          Стол станет архивным: играть и менять состояние будет нельзя, останется только просмотр.
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="finishOpen = false">Отмена</v-btn>
          <v-btn color="error" :loading="mutation.busy.value" :disabled="isSwitching || deleting" @click="finishTable">
            Завершить
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-main>
</template>

<style scoped>
:global(html.card-table-session-active) {
  overflow-y: hidden;
}

.card-table-shell {
  display: flex;
  flex-direction: column;
  min-height: 100vh;
  padding: 0;
}

.card-table-shell--play {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-surface-variant: 48, 60, 54;
  --v-theme-on-surface: 231, 236, 232;
  --v-theme-background: 20, 26, 23;
  flex: 1 1 auto;
  height: auto;
  min-height: 0;
  overflow: hidden;
  background: #141a17;
  color: #e7ece8;
}

.card-table-shell__header {
  flex: 0 0 auto;
}

.card-table-shell__topbar-actions {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  min-width: 0;
}

.card-table-shell--play .card-table-shell__header {
  padding: 4px 8px;
}

.card-table-shell__body {
  display: flex;
  flex: 1 1 auto;
  align-items: stretch;
  min-height: 0;
}

.card-table-shell__main {
  position: relative;
  flex: 1 1 auto;
  min-width: 0;
  min-height: 0;
  overflow: hidden;
}

.card-table-shell__content {
  min-height: 100%;
}

.card-table-shell--play .card-table-shell__content {
  height: 100%;
  min-height: 0;
}

.card-table-shell__switching {
  position: absolute;
  top: 8px;
  right: 8px;
  z-index: 20;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 10px;
  border: 1px solid rgba(143, 211, 182, 0.35);
  border-radius: 999px;
  background: rgba(20, 26, 23, 0.88);
  color: #8fd3b6;
  font-size: 12px;
  font-weight: 600;
  pointer-events: none;
}

.card-table-shell__chat {
  position: relative;
  flex: 0 0 360px;
  width: 360px;
  min-width: 0;
  min-height: 0;
  border-left: 1px solid rgba(var(--v-theme-divider), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
}

.card-table-shell__chat-close {
  position: absolute;
  top: 6px;
  right: 6px;
  z-index: 2;
}

.card-table-shell__chat :deep(.card-table-chat-panel) {
  height: 100%;
}

.card-table-shell__dialog {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}

.card-table-shell__turn-menu {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: #1d2522;
  color: #e7ece8;
}

@media (max-width: 1024px) {
  .card-table-shell__chat {
    position: fixed;
    top: 0;
    right: 0;
    bottom: 0;
    z-index: 10;
    height: auto;
  }
}
</style>
