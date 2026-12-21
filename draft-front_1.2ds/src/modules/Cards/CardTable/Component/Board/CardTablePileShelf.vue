<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableZoneActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneActionId';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';
import CardTableZonePile from '@/modules/Cards/CardTable/Component/Board/CardTableZonePile.vue';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    zones: CardTableZone[];
    currentUserId: number | null;
    variant?: 'active' | 'opponent' | 'table';
    orientation?: 'portrait' | 'landscape';
    readonly?: boolean;
  }>(),
  {
    variant: 'active',
    orientation: 'portrait',
    readonly: false,
  },
);

const emit = defineEmits<{
  preview: [card: CardInstanceView, zone: CardTableZone];
  zoneAction: [id: CardTableZoneActionId, zone: CardTableZone];
  drawMany: [count: number, zone: CardTableZone];
  drop: [cardId: number, zoneId: number, dropIndex: number];
}>();

/**
 * Порядок зон приходит из настройки стола (порядок шаблонов манифеста):
 * первые зоны занимают постоянные слоты, остальные доступны через переключатель.
 */
const orderedZones = computed(() =>
  [...props.zones].sort((left, right) => left.position - right.position || left.id - right.id),
);
const selectedIds = ref<(number | null)[]>(Array.from({ length: CARD_TABLE_BOARD.pileSlots }, () => null));
const slots = computed(() =>
  selectedIds.value.map((id) => (id === null ? null : (orderedZones.value.find((entry) => entry.id === id) ?? null))),
);

watch(
  orderedZones,
  (zones) => {
    const available = new Set(zones.map((zone) => zone.id));
    const next = selectedIds.value.map((id) => (id !== null && available.has(id) ? id : null));
    for (const zone of zones) {
      if (next.includes(zone.id)) continue;
      const empty = next.indexOf(null);
      if (empty === -1) break;
      next[empty] = zone.id;
    }
    selectedIds.value = next;
  },
  { immediate: true },
);

function onSwitch(slot: number, zone: CardTableZone): void {
  const next = [...selectedIds.value];
  const other = next.findIndex((id, index) => index !== slot && id === zone.id);
  if (other !== -1) next[other] = next[slot];
  next[slot] = zone.id;
  selectedIds.value = next;
}
</script>

<template>
  <div
    v-if="props.zones.length > 0 || $slots.center"
    class="pile-shelf"
    :class="{
      'pile-shelf--split': $slots.center,
      'pile-shelf--landscape': props.orientation === 'landscape',
    }"
  >
    <template v-for="(zone, index) in slots" :key="index">
      <CardTableZonePile
        v-if="zone"
        :detail="props.detail"
        :zone="zone"
        :current-user-id="props.currentUserId"
        :variant="props.variant"
        :orientation="props.orientation"
        :readonly="props.readonly"
        :switch-zones="orderedZones"
        @preview="(card, target) => emit('preview', card, target)"
        @zone-action="(id, target) => emit('zoneAction', id, target)"
        @draw-many="(count, target) => emit('drawMany', count, target)"
        @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
        @switch-zone="(target) => onSwitch(index, target)"
      />
      <div v-if="index === 0 && $slots.center" class="pile-shelf__center">
        <slot name="center" />
      </div>
    </template>
  </div>
</template>

<style scoped>
.pile-shelf {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  align-items: flex-end;
  min-width: 0;
  overflow: visible;
  overscroll-behavior: contain;
}

.pile-shelf--split {
  align-items: stretch;
  overflow: visible;
}

.pile-shelf--landscape {
  flex-direction: column;
  align-items: stretch;
  overflow: visible;
}

.pile-shelf__center {
  display: flex;
  flex: 1 1 auto;
  align-items: flex-end;
  gap: 8px;
  min-width: 0;
}
</style>
