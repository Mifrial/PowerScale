<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { useCurrentUser } from '@/modules/Core/User/init';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSyncHealth } from '@/modules/Cards/CardTable/Dto/Sync/CardTableSyncHealth';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableSetupService } from '@/modules/Cards/CardTable/Service/Instance/cardTableSetupService';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { cardTableChatNavigationService } from '@/modules/Cards/CardTable/Service/Instance/cardTableChatNavigationService';
import { CARD_TABLE_CHAT_LABELS } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_LABELS';
import CardTablePrepareView from '@/modules/Cards/CardTable/Component/Prepare/CardTablePrepareView.vue';
import CardTableBoard from '@/modules/Cards/CardTable/Component/Board/CardTableBoard.vue';
import CardTableChatPanel from '@/modules/Cards/CardTable/Component/Chat/CardTableChatPanel.vue';
import CardTableEditDialog from '@/modules/Cards/CardTable/Component/Shell/CardTableEditDialog.vue';

const props = defineProps<{ detail: CardTableDetail; syncHealth?: CardTableSyncHealth }>();
const emit = defineEmits<{
  updated: [detail: CardTableDetail];
  refresh: [];
  back: [];
  retrySync: [];
  reconnectSync: [];
}>();

const { currentUser, isGuest } = useCurrentUser();
const router = useRouter();
const editOpen = ref(false);
const deleting = ref(false);
const chatOpen = ref(false);
const detail = computed(() => props.detail);
const canOpenChat = computed(
  () => !isGuest.value && (detail.value.access === 'host' || detail.value.access === 'seat'),
);
const mutation = useCardTableMutation(
  (next) => emit('updated', next),
  undefined,
  () => props.detail.table.version,
);
const canManage = computed(() => cardTableViewService.canManage(detail.value, currentUser.value?.id));
const readiness = computed(() => cardTableSetupService.isTableReady(detail.value, currentUser.value?.id));
const typeLabel = computed(() =>
  cardTablePresentationService.getTypeLabelFromManifest(detail.value.manifest, detail.value.table),
);
const syncLabel = computed(() => {
  const status = props.syncHealth?.status ?? 'stopped';
  if (status === 'ok') return 'Синхронизация активна';
  if (status === 'connecting') return 'Подключение…';
  if (status === 'retrying') return 'Повтор подключения…';
  if (status === 'offline') return 'Синхронизация остановлена';

  return '';
});

function rename(name: string): void {
  editOpen.value = false;
  void mutation.run(detail.value.table.id, () =>
    getCardTableApi().updateTable({
      id: detail.value.table.id,
      name,
      expectedVersion: detail.value.table.version,
    }),
  );
}

function startTable(): void {
  void mutation.run(detail.value.table.id, () =>
    getCardTableApi().startTable({ id: detail.value.table.id, expectedVersion: detail.value.table.version }),
  );
}

function finishTable(): void {
  if (!window.confirm('Завершить стол? После завершения он станет архивом.')) return;
  void mutation.run(detail.value.table.id, () =>
    getCardTableApi().finishTable({ id: detail.value.table.id, expectedVersion: detail.value.table.version }),
  );
}

function cancelTable(): void {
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

function onUpdated(next: CardTableDetail): void {
  emit('updated', next);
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
  <v-main class="card-table-shell">
    <v-alert
      v-if="props.syncHealth && (props.syncHealth.status === 'retrying' || props.syncHealth.status === 'offline')"
      :type="props.syncHealth.status === 'offline' ? 'error' : 'warning'"
      density="compact"
      class="ma-3"
    >
      {{ props.syncHealth.lastError ?? syncLabel }}
      <template #append>
        <v-btn v-if="props.syncHealth.status === 'retrying'" size="small" variant="tonal" @click="emit('retrySync')">
          Повторить связь
        </v-btn>
        <v-btn v-else size="small" variant="tonal" @click="emit('reconnectSync')"> Переподключить </v-btn>
      </template>
    </v-alert>
    <div class="d-flex flex-wrap align-center ga-2 pa-3 border-b">
      <v-btn icon="mdi-arrow-left" variant="text" size="small" title="К списку столов" @click="emit('back')" />
      <div>
        <div class="text-h6">{{ detail.table.name }}</div>
        <div class="text-caption text-medium-emphasis">
          {{ typeLabel }} · {{ cardTablePresentationService.getStatusLabel(detail.table.status) }} · версия
          {{ detail.table.version }}
        </div>
      </div>
      <v-chip size="small" variant="tonal">{{ cardTablePresentationService.getRelationLabel(detail.access) }}</v-chip>
      <v-chip v-if="detail.table.status === 'running'" size="small" color="primary" variant="tonal">
        {{ cardTablePresentationService.getTurnSeatLabel(detail) }}
      </v-chip>
      <v-chip v-if="detail.table.status === 'finished'" size="small" color="grey"> Завершённый стол (архив) </v-chip>
      <v-chip
        v-if="props.syncHealth && syncLabel"
        size="small"
        variant="tonal"
        :color="props.syncHealth.status === 'ok' ? 'success' : 'warning'"
      >
        {{ syncLabel }}
      </v-chip>
      <v-btn
        v-if="canOpenChat"
        size="small"
        variant="tonal"
        prepend-icon="mdi-forum"
        class="card-table-chat-button"
        :title="CARD_TABLE_CHAT_LABELS.panelTitle"
        @click="chatOpen = !chatOpen"
      >
        {{ CARD_TABLE_CHAT_LABELS.panelButton }}
      </v-btn>
      <v-spacer />
      <template v-if="detail.table.status === 'preparing' && canManage">
        <v-btn size="small" variant="tonal" :disabled="mutation.busy.value" @click="editOpen = true">
          Переименовать
        </v-btn>
        <v-btn
          size="small"
          color="primary"
          :disabled="mutation.busy.value || deleting || !readiness.ready"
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
          :disabled="mutation.busy.value || deleting"
          @click="cancelTable"
        >
          Отменить стол
        </v-btn>
      </template>
      <v-btn
        v-if="detail.table.status === 'running' && canManage"
        size="small"
        color="error"
        variant="tonal"
        :disabled="mutation.busy.value || deleting"
        :loading="mutation.busy.value"
        @click="finishTable"
      >
        Завершить стол
      </v-btn>
    </div>

    <v-alert v-if="mutation.error.value" type="error" class="ma-3">
      {{ mutation.error.value }}
      <template #append>
        <v-btn v-if="mutation.conflict.value" size="small" variant="tonal" @click="emit('refresh')"> Обновить </v-btn>
        <v-btn
          v-else-if="mutation.canRetry.value"
          size="small"
          variant="tonal"
          :disabled="mutation.busy.value"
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
        <CardTablePrepareView
          v-if="detail.table.status === 'preparing'"
          :detail="detail"
          :current-user-id="currentUser?.id ?? null"
          @updated="onUpdated"
        />
        <CardTableBoard v-else :detail="detail" :current-user-id="currentUser?.id ?? null" @updated="onUpdated" />
      </div>
      <aside v-if="chatOpen && canOpenChat" class="card-table-shell__chat">
        <CardTableChatPanel
          :detail="detail"
          :readonly="detail.table.status === 'finished'"
          :open-entity="onChatOpenEntity"
          @refresh="emit('refresh')"
        />
      </aside>
    </div>

    <CardTableEditDialog v-model="editOpen" :name="detail.table.name" @save="rename" />
  </v-main>
</template>

<style scoped>
.card-table-shell {
  min-height: 100vh;
  padding: 0;
  display: flex;
  flex-direction: column;
}
.card-table-shell__body {
  display: flex;
  align-items: stretch;
  flex: 1 1 auto;
  min-height: 0;
}
.card-table-shell__main {
  flex: 1 1 auto;
  min-width: 0;
  min-height: 0;
}
.card-table-shell__chat {
  flex: 0 0 360px;
  width: 360px;
  min-width: 0;
  min-height: 0;
  border-left: 1px solid rgba(var(--v-theme-divider), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
}
.card-table-shell__chat :deep(.card-table-chat-panel) {
  height: 100%;
}
@media (max-width: 1024px) {
  .card-table-shell__chat {
    position: fixed;
    top: 64px;
    right: 0;
    bottom: 0;
    z-index: 10;
    height: auto;
  }
}
</style>
