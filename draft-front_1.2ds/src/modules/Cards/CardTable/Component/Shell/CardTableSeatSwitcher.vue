<script setup lang="ts">
import { computed } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';

const props = defineProps<{
  detail: CardTableDetail;
  activeSeatId?: number | null;
  switching?: boolean;
}>();
const emit = defineEmits<{ select: [seatId: number] }>();

const seats = computed(() => [...props.detail.seats].sort((left, right) => left.position - right.position));
const isVisible = computed(() => props.detail.table.hotSeat && props.detail.access === 'host');
const activeSeatId = computed(() => (props.activeSeatId !== undefined ? props.activeSeatId : props.detail.mySeatId));
const activeSeat = computed(() => seats.value.find((seat) => seat.id === activeSeatId.value) ?? null);
const activeLabel = computed(() => (activeSeat.value ? `Стул ${activeSeat.value.position}` : 'Стул'));

function selectSeat(seatId: number): void {
  if (seatId === activeSeatId.value) return;
  emit('select', seatId);
}
</script>

<template>
  <v-menu v-if="isVisible" location="bottom start">
    <template #activator="{ props: activatorProps }">
      <v-btn
        v-bind="activatorProps"
        class="card-table-seat-switcher"
        size="small"
        variant="tonal"
        append-icon="mdi-chevron-down"
        :aria-busy="props.switching ? 'true' : undefined"
      >
        {{ activeLabel }}
      </v-btn>
    </template>
    <v-list density="compact" class="card-table-seat-switcher__menu">
      <v-list-item
        v-for="seat in seats"
        :key="seat.id"
        :title="`Стул ${seat.position}`"
        :active="seat.id === activeSeatId"
        @click="selectSeat(seat.id)"
      />
    </v-list>
  </v-menu>
</template>

<style scoped>
.card-table-seat-switcher {
  min-width: 96px;
  justify-content: flex-start;
}

.card-table-seat-switcher__menu {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: #1d2522;
  color: #e7ece8;
}
</style>
