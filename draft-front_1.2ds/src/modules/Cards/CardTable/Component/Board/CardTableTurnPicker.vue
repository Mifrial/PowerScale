<script setup lang="ts">
import { ref, watch } from 'vue';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';

const props = defineProps<{
  modelValue: boolean;
  targets: CardTableSeat[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  select: [seatId: number];
}>();

const selected = ref<number | null>(null);
const items = ref<{ title: string; value: number }[]>([]);

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return;
    selected.value = null;
    items.value = props.targets.map((seat) => ({
      title: seat.turnOrder ? `Стул ${seat.position} · ${seat.turnOrder}-й по ходу` : `Стул ${seat.position}`,
      value: seat.id,
    }));
  },
);

function confirm(): void {
  if (selected.value === null) return;
  emit('select', selected.value);
  emit('update:modelValue', false);
}
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="420" @update:model-value="emit('update:modelValue', $event)">
    <v-card class="turn-picker-dialog">
      <v-card-title>Передать ход</v-card-title>
      <v-card-text>
        <v-select v-model="selected" :items="items" label="Стул" density="comfortable" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Отмена</v-btn>
        <v-btn color="primary" :disabled="selected === null" @click="confirm">Передать</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.turn-picker-dialog {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}
</style>
