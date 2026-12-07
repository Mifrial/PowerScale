<script setup lang="ts">
import { computed, watch } from 'vue';
import type { MapDetail } from '@/modules/Roleplay/Map/Dto/MapDetail';
import type { MapHit } from '@/modules/Roleplay/Map/Dto/MapHit';
import type { MapVariant } from '@/modules/Roleplay/Map/Dto/MapVariant';
import type { MapSymbolZone } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import { useMapViewer } from '@/modules/Roleplay/Map/Composables/useMapViewer';
import MapCanvas from '@/modules/Roleplay/Map/Component/Map/MapCanvas.vue';
import MapInfoPanel from '@/modules/Roleplay/Map/Component/Map/MapInfoPanel.vue';

const props = defineProps<{
  map: MapDetail;
  variant: MapVariant | null;
  selected: MapHit | null;
}>();

const emit = defineEmits<{
  'update:selected': [hit: MapHit | null];
  'open-linked-map': [mapId: number];
}>();

const selected = computed<MapHit | null>({
  get: () => props.selected,
  set: (hit) => emit('update:selected', hit),
});

const viewer = useMapViewer({
  map: computed(() => props.map),
  variant: computed(() => props.variant),
  selected,
});

const FOOTPRINT_ZONE: MapSymbolZone = 'base';

watch(
  () => [props.map.id, props.variant?.id],
  () => viewer.fitToView(),
);

defineExpose({
  fit: viewer.fitToView,
  zoomBy: viewer.zoomBy,
});
</script>

<template>
  <div class="map-viewer">
    <MapCanvas
      :map="props.map"
      :variant="props.variant"
      :viewport="viewer.viewport.value"
      :revision="0"
      :show-labels="false"
      :selected="props.selected"
      :selected-target="null"
      :selected-ids="[]"
      :marquee="null"
      :live-drag="null"
      :selected-symbol-id="null"
      :footprint-editing="false"
      :footprint-zone="FOOTPRINT_ZONE"
      :footprint-preview="[]"
      :footprint-anchors="[]"
      :footprint-handles="[]"
      :footprint-active="null"
      :live-symbol="null"
      :symbol-tick="0"
      :route="null"
      :draft-area="[]"
      :draft-line="[]"
      :rect-points="[]"
      :calibration-points="[]"
      :ruler-points="[]"
      :ruler-label="null"
      tool="view"
      :cursor="viewer.cursor.value"
      :recognition-mask="null"
      :recognition-paths="[]"
      :recognition-excluded="[]"
      :sprite-assets="props.map.spriteAssets ?? []"
      :clip-world="true"
      :editing="false"
      :view-mode="true"
      @pointer-down="viewer.onPointerDown"
      @pointer-move="viewer.onPointerMove"
      @pointer-up="viewer.onPointerUp"
      @wheel="viewer.zoomAt"
      @resize="viewer.resize"
    />

    <MapInfoPanel
      v-if="props.selected !== null"
      class="map-viewer__info"
      :map="props.map"
      :selected="props.selected"
      :active-index="null"
      :editing="false"
      view-only
      @close="emit('update:selected', null)"
      @open-linked-map="emit('open-linked-map', $event)"
    />
  </div>
</template>

<style scoped>
.map-viewer {
  position: relative;
  flex: 1 1 auto;
  min-height: 0;
}

/* Карточка места поверх карты, как в просмотре библиотеки. */
.map-viewer__info {
  position: absolute;
  top: 12px;
  right: 12px;
  z-index: 2;
  width: min(320px, calc(100% - 24px));
  max-height: calc(100% - 24px);
  overflow-y: auto;
}
</style>
