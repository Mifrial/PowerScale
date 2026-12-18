<script setup lang="ts">
import { ref, watch } from 'vue';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';

const props = defineProps<{
  modelValue: boolean;
  title: string;
  targets: { seat: CardTableSeat; zone: CardTableZone }[];
  hotSeat?: boolean;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  select: [zoneId: number];
}>();

const selected = ref<number | null>(null);
const items = ref<{ title: string; value: number }[]>([]);

watch(
  () => props.modelValue,
  (open) => {
    if (open) {
      selected.value = null;
      items.value = props.targets.map((target) => ({
        title: props.hotSeat
          ? cardTablePresentationService.getSeatUserLabel(target.seat, true)
          : `Стул ${target.seat.position} · ${target.seat.userId !== null ? `игрок #${target.seat.userId}` : 'свободен'}`,
        value: target.zone.id,
      }));
    }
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
    <v-card class="transfer-dialog">
      <v-card-title>{{ props.title }}</v-card-title>
      <v-card-text>
        <v-select v-model="selected" :items="items" label="Целевой стул" density="comfortable" />
        <div v-if="items.length === 0" class="text-medium-emphasis">Нет доступных столов</div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Отмена</v-btn>
        <v-btn color="primary" :disabled="selected === null" @click="confirm">Подтвердить</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.transfer-dialog {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}
</style>
