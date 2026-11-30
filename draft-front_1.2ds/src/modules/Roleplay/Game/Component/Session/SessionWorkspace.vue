<script setup lang="ts">
import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';
import type { SessionPanelLayout } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelLayout';
import { SESSION_PANEL_META } from '@/modules/Roleplay/Game/Constant/Session/SESSION_PANEL_META';
import SessionPanelFrame from '@/modules/Roleplay/Game/Component/Session/SessionPanelFrame.vue';

const props = defineProps<{ panels: SessionPanelLayout[] }>();

const emit = defineEmits<{
  resizeStart: [id: SessionPanelId, event: PointerEvent];
  close: [id: SessionPanelId];
}>();
</script>

<template>
  <div class="session-workspace">
    <template v-for="panel in props.panels" :key="panel.id">
      <SessionPanelFrame
        :id="panel.id"
        :title="SESSION_PANEL_META[panel.id].title"
        :icon="SESSION_PANEL_META[panel.id].icon"
        :width="panel.width"
        :grow="panel.grow"
        :hidden="!panel.visible"
        @close="emit('close', panel.id)"
      >
        <slot :name="panel.id" />
      </SessionPanelFrame>
      <div
        v-if="panel.visible && !panel.grow"
        class="session-workspace__resizer"
        role="separator"
        aria-orientation="vertical"
        @pointerdown.prevent="emit('resizeStart', panel.id, $event)"
      />
    </template>
  </div>
</template>

<style scoped>
.session-workspace {
  display: flex;
  flex: 1 1 auto;
  align-items: stretch;
  min-width: 0;
  height: 100%;
  overflow: hidden;
}

.session-workspace__resizer {
  flex: 0 0 6px;
  width: 6px;
  cursor: col-resize;
  background: transparent;
  transition: background-color 0.15s ease;
}

.session-workspace__resizer:hover {
  background: rgba(var(--v-theme-primary), 0.25);
}
</style>
