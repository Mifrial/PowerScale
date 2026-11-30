<script setup lang="ts">
import { ChatThread } from '@/modules/Messages/Chat/init';
import type { GameChatPanelModel } from '@/modules/Roleplay/Game/Dto/ChatPanel/GameChatPanelModel';
import type { GameChatPanelActions } from '@/modules/Roleplay/Game/Dto/ChatPanel/GameChatPanelActions';

const props = defineProps<{
  model: GameChatPanelModel;
  actions: GameChatPanelActions;
  active: boolean;
  /** Панель встроена в оболочку: высота берётся у контейнера, а не у окна. */
  embedded?: boolean;
}>();
</script>

<template>
  <v-alert v-if="props.model.notice" type="info" variant="tonal" density="compact" class="mb-3">
    {{ props.model.notice }}
  </v-alert>
  <v-alert v-if="props.model.loadError" type="error" variant="tonal" density="compact" class="mb-3">
    <div class="d-flex align-center ga-2">
      <span>{{ props.model.loadError }}</span>
      <v-btn variant="tonal" color="primary" size="small" @click="props.actions.retry()">Попробовать снова</v-btn>
    </div>
  </v-alert>

  <ChatThread
    v-if="props.active && props.model.chatId !== null"
    :chat-id="props.model.chatId"
    :speakers="props.model.speakers"
    :active-speaker-key="props.model.activeSpeakerKey"
    :speaker-action="props.model.speakerAction"
    :renderer-context="props.model.rendererContext"
    :open-entity="props.actions.openEntity"
    :token-sources="props.model.tokenSources"
    :process-attachments="props.model.processAttachments"
    :message-thread="props.model.messageThread"
    :build-folds="props.model.buildFolds"
    :live-fold-ids="props.model.liveFoldIds"
    empty-label="Чат игры доступен в мессенджере"
    class="game-chat-thread"
    :class="{ 'game-chat-thread--embedded': props.embedded }"
    @update:active-speaker-key="props.actions.onSpeakerKeyChange"
  />
  <v-card
    v-else-if="props.model.chatId === null"
    class="game-chat-empty"
    :class="{ 'game-chat-empty--embedded': props.embedded }"
  >
    <v-card-text class="text-medium-emphasis text-center pa-8">Игровой чат ещё не создан</v-card-text>
  </v-card>

  <v-snackbar
    :model-value="props.model.processNotice !== null"
    :timeout="6000"
    location="top"
    @update:model-value="props.actions.clearProcessNotice()"
  >
    <div v-if="props.model.processNotice" class="d-flex align-center ga-2">
      <span class="text-body-2">{{ props.model.processNotice.text }}</span>
      <v-btn v-if="props.model.processNotice.continueLabel" variant="text" @click="props.actions.continueProcess()">
        {{ props.model.processNotice.continueLabel }}
      </v-btn>
      <v-btn icon="mdi-close" size="small" variant="text" @click="props.actions.clearProcessNotice()" />
    </div>
  </v-snackbar>
</template>

<style scoped>
.game-chat-thread {
  --chat-thread-chrome: 70px;
  flex: 79 1 0;
  min-width: 0;
  height: calc(100vh - var(--v-layout-top) - 70px);
}
.game-chat-thread :deep(.chat-thread-root),
.game-chat-thread :deep(.chat-thread) {
  width: 100%;
  min-width: 0;
  height: 100%;
}
.game-chat-empty {
  flex: 79 1 0;
  min-width: 0;
  border: 1px dashed rgba(var(--v-theme-divider), var(--v-border-opacity));
}

.game-chat-thread--embedded {
  flex: 1 1 0;
  height: auto;
  min-height: 0;
}

.game-chat-empty--embedded {
  flex: 1 1 auto;
  height: auto;
}
</style>
