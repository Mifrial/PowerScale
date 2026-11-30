<script setup lang="ts">
import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';

const props = defineProps<{
  id: SessionPanelId;
  /** Только для доступности: видимой шапки у панели нет. */
  title: string;
  width: number;
  grow: boolean;
  /** Скрытая панель остаётся смонтированной: её диалоги и подписки продолжают жить. */
  hidden?: boolean;
  /** Отступы для контента; сцена занимает панель вплотную. */
  padded?: boolean;
}>();
</script>

<template>
  <section
    class="session-panel"
    :class="{
      'session-panel--grow': props.grow,
      'session-panel--hidden': props.hidden,
      'session-panel--padded': props.padded,
    }"
    :style="props.grow ? undefined : { width: `${props.width}px` }"
    :data-panel="props.id"
    :aria-label="props.title"
  >
    <div class="session-panel__body">
      <slot />
    </div>
  </section>
</template>

<style scoped>
.session-panel {
  display: flex;
  flex: 0 0 auto;
  flex-direction: column;
  min-width: 260px;
  height: 100%;
  min-height: 0;
  overflow: hidden;
  border-right: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.session-panel--grow {
  flex: 1 1 0;
  min-width: 360px;
}

.session-panel--hidden {
  display: none;
}

.session-panel__body {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  min-height: 0;
  overflow: hidden;
}

.session-panel--padded .session-panel__body {
  padding: 8px;
}
</style>
