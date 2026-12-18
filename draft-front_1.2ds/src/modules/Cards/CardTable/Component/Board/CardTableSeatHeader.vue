<script setup lang="ts">
import { computed, ref } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSeatLayout } from '@/modules/Cards/CardTable/Dto/Board/CardTableSeatLayout';
import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import CardTableCounterDialog from '@/modules/Cards/CardTable/Component/Board/CardTableCounterDialog.vue';

const props = defineProps<{
  detail: CardTableDetail;
  layout: CardTableSeatLayout;
  currentUserId: number | null;
  variant: 'active' | 'opponent';
}>();

const emit = defineEmits<{ updated: [detail: CardTableDetail] }>();

const handLabel = computed(() => cardTablePresentationService.getHandCountByNumberLabel(props.layout.handCount));
const canEditCounters = computed(() =>
  cardTableViewService.canEditCounter(props.detail, 'seat', props.layout.seat.id, props.currentUserId),
);
const counterMenuVisible = computed(() => props.layout.seat.counters.length > 0 || canEditCounters.value);
const counterOpen = ref(false);

function counterLabel(counter: Counter): string {
  return `${cardTablePresentationService.getCounterTypeLabel(props.detail.manifest, counter.type)} ${counter.count}`;
}
</script>

<template>
  <header class="seat-header" :class="`seat-header--${props.variant}`">
    <span class="seat-header__label" :title="props.layout.label">{{ props.layout.label }}</span>
    <v-chip v-if="props.layout.isTurn" size="x-small" color="primary" variant="tonal">Ход</v-chip>
    <v-chip size="x-small" variant="tonal">{{ handLabel }}</v-chip>
    <span v-for="counter in props.layout.seat.counters" :key="counter.type" class="seat-header__counter">
      {{ counterLabel(counter) }}
    </span>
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
  </header>
</template>

<style scoped>
.seat-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  min-width: 0;
  padding: 2px 4px;
}

.seat-header__label {
  overflow: hidden;
  max-width: 220px;
  color: #e7ece8;
  font-size: 13px;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.seat-header--opponent .seat-header__label {
  max-width: 140px;
  font-size: 12px;
}

.seat-header__counter {
  padding: 0 6px;
  border: 1px solid rgba(198, 161, 91, 0.5);
  border-radius: 999px;
  color: #f0d9a8;
  font-size: 10px;
  font-weight: 700;
  white-space: nowrap;
}
</style>
