<script setup lang="ts">
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import CardTableCounterEditor from '@/modules/Cards/CardTable/Component/Board/CardTableCounterEditor.vue';

const props = defineProps<{
  detail: CardTableDetail;
  seat: CardTableSeat;
  currentUserId: number | null;
}>();

const emit = defineEmits<{ updated: [detail: CardTableDetail] }>();
</script>

<template>
  <div class="seat-counters">
    <div class="text-caption text-medium-emphasis mb-1">Счётчики стула</div>
    <CardTableCounterEditor
      :detail="props.detail"
      target-type="seat"
      :target-id="props.seat.id"
      :counters="props.seat.counters"
      :current-user-id="props.currentUserId"
      @updated="emit('updated', $event)"
    />
  </div>
</template>
