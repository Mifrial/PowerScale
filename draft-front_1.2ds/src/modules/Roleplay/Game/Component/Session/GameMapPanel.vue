<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useFullscreen } from '@/modules/Core/UI/Composables/useFullscreen';
import { useGameMapPanel } from '@/modules/Roleplay/Game/Composables/useGameMapPanel';

const MapViewer = defineAsyncComponent(() => import('@/modules/Roleplay/Map/Component/Map/MapViewer.vue'));

const props = defineProps<{
  gameId: number;
  active: boolean;
}>();

const {
  maps,
  canManage,
  loading,
  error,
  detail,
  viewing,
  current,
  variantId,
  variant,
  selected,
  loadList,
  open,
  openByMapId,
  returnToCurrent,
  selectVariant,
} = useGameMapPanel(
  computed(() => props.gameId),
  computed(() => props.active),
);

const viewer = ref<{ fit: () => void; zoomBy: (factor: number) => void } | null>(null);
const viewerRoot = ref<HTMLElement | null>(null);

const selectableMaps = computed(() => maps.value.filter((row) => !row.isBroken));
const variantItems = computed(() =>
  (detail.value?.variants ?? []).map((item) => ({
    value: item.id,
    title: item.label || `Эпоха ${item.id}`,
  })),
);
const showVariant = computed(() => variantItems.value.length > 1);

// Только CSS-оверлей: нативный fullscreen скрыл бы меню и диалоги в `body`.
const {
  full: mapFull,
  toggle: toggleViewerFullscreen,
  close: closeViewerFullscreen,
} = useFullscreen(() => viewerRoot.value, undefined, { native: false });

async function toggleFullscreen(): Promise<void> {
  const expanding = !mapFull.value;
  await toggleViewerFullscreen();
  if (expanding) window.requestAnimationFrame(() => viewer.value?.fit());
}

function onViewerKeydown(event: KeyboardEvent): void {
  if (!mapFull.value || event.key !== 'Escape') return;
  if (document.querySelector('.v-overlay--active') !== null) return;
  void closeViewerFullscreen();
}

onMounted(() => window.addEventListener('keydown', onViewerKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onViewerKeydown));

watch(
  () => detail.value?.id,
  () => viewer.value?.fit(),
);

function onVariantChange(value: number): void {
  selectVariant(value);
  window.requestAnimationFrame(() => viewer.value?.fit());
}

function onLinkedMap(mapId: number): void {
  void openByMapId(mapId);
}

function retry(): void {
  void loadList();
}

defineExpose({
  open,
  reload: loadList,
  returnToCurrent,
  viewing,
  current,
  canManage,
});
</script>

<template>
  <div class="game-map-panel">
    <v-alert v-if="error" type="error" variant="tonal" density="compact" class="ma-2">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="text" @click="retry">Повторить</v-btn>
      </template>
    </v-alert>

    <div
      v-if="detail !== null"
      ref="viewerRoot"
      class="game-map-panel__viewer"
      :class="{ 'game-map-panel__viewer--full': mapFull }"
    >
      <MapViewer
        ref="viewer"
        :map="detail"
        :variant="variant"
        :selected="selected"
        @update:selected="selected = $event"
        @open-linked-map="onLinkedMap"
      />

      <div v-if="showVariant" class="game-map-panel__epoch">
        <v-select
          :model-value="variantId"
          :items="variantItems"
          item-title="title"
          item-value="value"
          density="compact"
          variant="solo"
          hide-details
          flat
          label="Эпоха"
          @update:model-value="onVariantChange"
        />
      </div>

      <div class="game-map-panel__controls">
        <v-btn
          icon="mdi-magnify-minus"
          size="small"
          variant="flat"
          color="surface-variant"
          title="Уменьшить"
          @click="viewer?.zoomBy(0.9)"
        />
        <v-btn
          icon="mdi-magnify-plus"
          size="small"
          variant="flat"
          color="surface-variant"
          title="Увеличить"
          @click="viewer?.zoomBy(1.1)"
        />
        <v-btn
          :icon="mapFull ? 'mdi-fullscreen-exit' : 'mdi-fullscreen'"
          size="small"
          variant="flat"
          color="surface-variant"
          :title="mapFull ? 'Выйти из полноэкранного режима' : 'На весь экран'"
          @click="toggleFullscreen"
        />
      </div>
    </div>

    <v-progress-linear v-if="loading && detail === null" indeterminate />

    <v-alert v-else-if="!loading && selectableMaps.length === 0" type="info" variant="tonal" class="ma-2">
      {{ canManage ? 'В игре пока нет карт.' : 'Ведущий ещё не открыл игрокам ни одной карты.' }}
    </v-alert>

    <div v-else-if="!loading && detail === null" class="game-map-panel__empty">
      <v-btn variant="tonal" :loading="loading" @click="returnToCurrent">Открыть текущую карту</v-btn>
    </div>
  </div>
</template>

<style scoped>
.game-map-panel {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  min-height: 0;
}

.game-map-panel__viewer {
  position: relative;
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  min-height: 0;
  overflow: hidden;
  background: #ece7db;
}

/* Карта на весь экран: разворачивается сам просмотр, диалоги остаются поверх. */
.game-map-panel__viewer--full {
  position: fixed;
  inset: 0;
  z-index: 1900;
  width: auto;
  height: 100dvh;
  max-height: none;
  background: rgb(var(--v-theme-background));
}

.game-map-panel__epoch {
  position: absolute;
  top: 12px;
  left: 12px;
  z-index: 3;
  width: min(240px, calc(100% - 140px));
}

.game-map-panel__epoch :deep(.v-field) {
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 2px 10px rgba(var(--v-theme-scrim), 0.18);
}

.game-map-panel__controls {
  position: absolute;
  right: 12px;
  bottom: 12px;
  z-index: 3;
  display: flex;
  gap: 6px;
}

.game-map-panel__empty {
  display: flex;
  flex: 1 1 auto;
  align-items: center;
  justify-content: center;
  min-height: 0;
}
</style>
