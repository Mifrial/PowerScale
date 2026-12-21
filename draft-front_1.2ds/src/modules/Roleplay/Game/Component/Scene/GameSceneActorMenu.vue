<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted } from 'vue';
import type {
  GameSceneActorMenuCode,
  GameSceneActorMenuItem,
} from '@/modules/Roleplay/Game/Service/GameSceneActorMenuService';

/**
 * Меню действий по фигуре поверх карты.
 *
 * Живёт на `body`, поэтому в полноэкранном режиме карты остаётся доступным:
 * карта — CSS-оверлей ниже стека Vuetify, а меню выше карты и ниже диалогов.
 */
const props = defineProps<{
  open: boolean;
  /** Экранная точка клика по фигуре. */
  x: number;
  y: number;
  title: string;
  items: GameSceneActorMenuItem[];
}>();

const emit = defineEmits<{
  select: [code: GameSceneActorMenuCode];
  close: [];
}>();

const MENU_WIDTH = 240;
const ITEM_HEIGHT = 44;
const MARGIN = 8;

/** Держим меню у курсора, но не выпускаем за края viewport. */
const panelStyle = computed(() => {
  const height = props.items.length * ITEM_HEIGHT + 44;
  const left = Math.min(Math.max(MARGIN, props.x), window.innerWidth - MENU_WIDTH - MARGIN);
  const top = Math.min(Math.max(MARGIN, props.y), window.innerHeight - height - MARGIN);

  return {
    left: `${left}px`,
    top: `${top}px`,
    width: `${MENU_WIDTH}px`,
  };
});

function onKeydown(event: KeyboardEvent): void {
  if (!props.open || event.key !== 'Escape') return;
  emit('close');
}

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
  <Teleport to="body">
    <div v-if="props.open" data-scene-actor-menu>
      <div class="scene-actor-menu__backdrop" @click="emit('close')" @contextmenu.prevent />
      <div class="scene-actor-menu__panel" :style="panelStyle">
        <div class="scene-actor-menu__title">{{ props.title }}</div>
        <v-list density="compact" nav>
          <v-list-item
            v-for="item in props.items"
            :key="item.code"
            :prepend-icon="item.icon"
            :title="item.title"
            @click="emit('select', item.code)"
          />
        </v-list>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.scene-actor-menu__backdrop {
  position: fixed;
  inset: 0;
  z-index: 1945;
}

.scene-actor-menu__panel {
  position: fixed;
  z-index: 1950;
  overflow: hidden;
  border-radius: 12px;
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 12px 32px rgba(var(--v-theme-scrim), 0.32);
}

.scene-actor-menu__title {
  overflow: hidden;
  padding: 10px 12px 4px;
  font-size: 0.75rem;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
  opacity: 0.7;
}
</style>
