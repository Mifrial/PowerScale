<script setup lang="ts">
import { computed } from 'vue';
import { ChatThread } from '@/modules/Messages/Chat/init';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { CARD_TABLE_CHAT_LABELS } from '@/modules/Cards/CardTable/Constant/Chat/CARD_TABLE_CHAT_LABELS';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    readonly?: boolean;
    openEntity?: (ref: string) => void;
  }>(),
  {
    readonly: false,
  },
);

const emit = defineEmits<{ refresh: [] }>();

const chatId = computed(() => props.detail.table.chatId);
const readOnly = computed(() => props.readonly || props.detail.table.status === 'finished');
</script>

<template>
  <div class="card-table-chat-panel">
    <div class="card-table-chat-panel__header">
      <v-icon size="small" class="mr-1">mdi-forum</v-icon>
      <span class="text-subtitle-2">{{ CARD_TABLE_CHAT_LABELS.panelTitle }}</span>
    </div>
    <v-card v-if="chatId === null" class="card-table-chat-panel__unavailable">
      <v-card-text class="text-center pa-6">
        <div class="text-medium-emphasis mb-4">{{ CARD_TABLE_CHAT_LABELS.unavailable }}</div>
        <v-btn variant="tonal" color="primary" size="small" @click="emit('refresh')">
          {{ CARD_TABLE_CHAT_LABELS.retry }}
        </v-btn>
      </v-card-text>
    </v-card>
    <ChatThread
      v-else
      :chat-id="chatId"
      :empty-label="CARD_TABLE_CHAT_LABELS.empty"
      :read-only="readOnly"
      :open-entity="props.openEntity"
      class="card-table-chat-panel__thread"
    />
  </div>
</template>

<style scoped>
.card-table-chat-panel {
  --chat-thread-chrome: 110px;
  display: flex;
  flex-direction: column;
  width: 100%;
  min-width: 0;
  min-height: 0;
  height: 100%;
}
.card-table-chat-panel__header {
  display: flex;
  align-items: center;
  padding: 10px 12px;
  border-bottom: 1px solid rgba(var(--v-theme-divider), var(--v-border-opacity));
}
.card-table-chat-panel__unavailable {
  border: 1px dashed rgba(var(--v-theme-divider), var(--v-border-opacity));
  margin: 12px;
}
.card-table-chat-panel__thread {
  flex: 1 1 auto;
  min-height: 0;
  height: 100%;
}
.card-table-chat-panel :deep(.chat-thread-root),
.card-table-chat-panel :deep(.chat-thread) {
  width: 100%;
  min-width: 0;
  min-height: 0;
  height: 100%;
}
</style>
