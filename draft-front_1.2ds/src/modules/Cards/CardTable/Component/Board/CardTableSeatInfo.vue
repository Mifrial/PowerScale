<script setup lang="ts">
import { computed, ref } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSeatLayout } from '@/modules/Cards/CardTable/Dto/Board/CardTableSeatLayout';
import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTableCounterService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCounterService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import CardTableCounterDialog from '@/modules/Cards/CardTable/Component/Board/CardTableCounterDialog.vue';

const props = defineProps<{
  detail: CardTableDetail;
  layout: CardTableSeatLayout;
  currentUserId: number | null;
}>();

const emit = defineEmits<{ updated: [detail: CardTableDetail] }>();

const handLabel = computed(() => cardTablePresentationService.getHandCountByNumberLabel(props.layout.handCount));
const canEditCounters = computed(() =>
  cardTableViewService.canEditCounter(props.detail, 'seat', props.layout.seat.id, props.currentUserId),
);
const availableCounterTypes = computed(() =>
  cardTableCounterService.getAvailableTypes(
    props.detail.manifest,
    props.layout.seat.counters.map((counter) => counter.type),
  ),
);
const counterMenuVisible = computed(
  () => props.layout.seat.counters.length > 0 || (canEditCounters.value && availableCounterTypes.value.length > 0),
);
const counterOpen = ref(false);

function counterLabel(counter: Counter): string {
  return `${cardTablePresentationService.getCounterTypeLabel(props.detail.manifest, counter.type)} ${counter.count}`;
}
</script>

<template>
  <div class="seat-info">
    <div class="seat-info__main">
      <i v-if="props.layout.isTurn" class="mdi mdi-play seat-info__turn" aria-label="Ваш ход" />
      <span class="seat-info__label" :title="props.layout.label">{{ props.layout.label }}</span>
      <v-btn
        v-if="counterMenuVisible"
        icon="mdi-counter"
        size="x-small"
        variant="text"
        density="comfortable"
        title="Счётчики стула"
        aria-label="Счётчики стула"
        @click="counterOpen = true"
      />
    </div>
    <div class="seat-info__line">{{ handLabel }}</div>
    <div
      v-for="counter in props.layout.seat.counters"
      :key="counter.type"
      class="seat-info__line seat-info__line--counter"
    >
      <i class="mdi mdi-circle seat-info__dot" aria-hidden="true" />
      {{ counterLabel(counter) }}
    </div>
    <CardTableCounterDialog
      v-if="counterOpen"
      v-model="counterOpen"
      :detail="props.detail"
      target-type="seat"
      :target-id="props.layout.seat.id"
      :counters="props.layout.seat.counters"
      :current-user-id="props.currentUserId"
      title="Счётчики стула"
      @updated="emit('updated', $event)"
    />
  </div>
</template>

<style scoped>
.seat-info {
  display: flex;
  flex-direction: column;
  gap: 1px;
  min-width: 0;
  max-width: 170px;
  padding: 2px 5px;
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 8px;
  background: rgba(10, 14, 12, 0.35);
  color: #e7ece8;
  font-size: 11px;
}

.seat-info__main {
  display: flex;
  align-items: center;
  gap: 4px;
  min-width: 0;
}

.seat-info__turn {
  flex: 0 0 auto;
  color: #7ddc9f;
  font-size: 13px;
  filter: drop-shadow(0 0 4px rgba(125, 220, 159, 0.6));
}

.seat-info__label {
  overflow: hidden;
  flex: 1;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.seat-info__line {
  overflow: hidden;
  color: rgba(231, 236, 232, 0.68);
  font-size: 11px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.seat-info__line--counter {
  display: flex;
  align-items: center;
  gap: 4px;
  color: #f0d9a8;
}

.seat-info__dot {
  font-size: 7px;
}
</style>
