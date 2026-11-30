<script setup lang="ts">
import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';

const props = defineProps<{
  id: SessionPanelId;
  title: string;
  icon: string;
  width: number;
  grow: boolean;
  /** Скрытая панель остаётся смонтированной: её диалоги и подписки продолжают жить. */
  hidden?: boolean;
}>();

const emit = defineEmits<{ close: [] }>();
</script>

<template>
  <section
    class="session-panel"
    :class="{ 'session-panel--grow': props.grow, 'session-panel--hidden': props.hidden }"
    :style="props.grow ? undefined : { width: `${props.width}px` }"
    :aria-label="props.title"
  >
    <header class="session-panel__header">
      <v-icon size="18" class="mr-2">{{ props.icon }}</v-icon>
      <span class="session-panel__title">{{ props.title }}</span>
      <v-spacer />
      <v-btn
        icon="mdi-close"
        size="x-small"
        variant="text"
        :aria-label="`Скрыть панель «${props.title}»`"
        type="button"
        @click="emit('close')"
      />
    </header>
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

.session-panel__header {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  height: 44px;
  padding: 0 8px 0 12px;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.session-panel__title {
  font-size: 0.875rem;
  font-weight: 600;
}

.session-panel__body {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  min-height: 0;
  overflow: hidden;
  padding: 8px;
}
</style>
