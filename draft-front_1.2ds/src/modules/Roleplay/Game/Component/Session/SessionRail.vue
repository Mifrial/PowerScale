<script setup lang="ts">
import { ref } from 'vue';
import type { SessionCommand } from '@/modules/Roleplay/Game/Dto/Session/SessionCommand';
import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';
import SessionRailCommand from '@/modules/Roleplay/Game/Component/Session/SessionRailCommand.vue';

const props = defineProps<{
  lifecycleCommands: SessionCommand[];
  gameCommands: SessionCommand[];
  sceneCommands: SessionCommand[];
  panelToggles: SessionCommand[];
}>();

const emit = defineEmits<{
  exit: [];
  /** Перестановка панелей: иконки рейла задают их порядок слева направо. */
  reorderPanel: [from: SessionPanelId, to: SessionPanelId];
}>();

const dragging = ref<SessionPanelId | null>(null);
const over = ref<SessionPanelId | null>(null);

function panelOf(command: SessionCommand): SessionPanelId | null {
  return command.panelId ?? null;
}

function onPanelDragStart(event: DragEvent, command: SessionCommand): void {
  const panel = panelOf(command);
  if (panel === null) return;
  dragging.value = panel;
  over.value = null;
  if (event.dataTransfer !== null) {
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', panel);
  }
}

function onPanelDragOver(command: SessionCommand): void {
  const panel = panelOf(command);
  if (panel === null || dragging.value === null || panel === dragging.value) return;
  over.value = panel;
}

function onPanelDrop(event: DragEvent, command: SessionCommand): void {
  event.preventDefault();
  const from = dragging.value;
  const to = panelOf(command);
  dragging.value = null;
  over.value = null;
  if (from !== null && to !== null && from !== to) {
    emit('reorderPanel', from, to);
  }
}

function onPanelDragEnd(): void {
  dragging.value = null;
  over.value = null;
}
</script>

<template>
  <aside class="session-rail" aria-label="Команды игровой сессии">
    <div class="session-rail__group">
      <v-btn icon size="small" variant="text" aria-label="Выйти из игрового режима" type="button" @click="emit('exit')">
        <v-icon size="20">mdi-arrow-left</v-icon>
        <v-tooltip activator="parent" location="end">Выйти в карточку игры</v-tooltip>
      </v-btn>
      <SessionRailCommand v-for="command in props.lifecycleCommands" :key="command.id" :command="command" />
    </div>

    <v-divider class="my-2" />

    <div class="session-rail__group">
      <SessionRailCommand v-for="command in props.gameCommands" :key="command.id" :command="command" />
    </div>

    <template v-if="props.sceneCommands.length > 0">
      <v-divider class="my-2" />
      <div class="session-rail__group">
        <SessionRailCommand v-for="command in props.sceneCommands" :key="command.id" :command="command" />
      </div>
    </template>

    <v-spacer />

    <v-divider class="my-2" />
    <div class="session-rail__group session-rail__group--panels">
      <div
        v-for="command in props.panelToggles"
        :key="command.id"
        class="session-rail__panel"
        :class="{
          'session-rail__panel--dragging': dragging !== null && dragging === command.panelId,
          'session-rail__panel--over': over !== null && over === command.panelId,
        }"
        draggable="true"
        @dragstart="onPanelDragStart($event, command)"
        @dragover.prevent="onPanelDragOver(command)"
        @drop="onPanelDrop($event, command)"
        @dragend="onPanelDragEnd"
      >
        <SessionRailCommand :command="command" />
      </div>
    </div>
  </aside>
</template>

<style scoped>
.session-rail {
  display: flex;
  flex: 0 0 56px;
  flex-direction: column;
  width: 56px;
  height: 100%;
  padding: 8px 0;
  overflow-y: auto;
  border-right: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
}

.session-rail__group {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
}

.session-rail__group--panels {
  gap: 2px;
}

.session-rail__panel {
  display: flex;
  justify-content: center;
  border-radius: 8px;
  cursor: grab;
}

.session-rail__panel--dragging {
  opacity: 0.45;
}

.session-rail__panel--over {
  box-shadow: inset 0 2px 0 rgb(var(--v-theme-primary));
}
</style>
