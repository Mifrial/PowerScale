<script setup lang="ts">
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';
import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';
import CardTableCounterEditor from '@/modules/Cards/CardTable/Component/Board/CardTableCounterEditor.vue';

const props = defineProps<{
  modelValue: boolean;
  detail: CardTableDetail;
  targetType: CounterTargetType;
  targetId: number | null;
  counters: Counter[];
  currentUserId: number | null;
  title: string;
  initialType?: string | null;
  initialCount?: number | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  updated: [detail: CardTableDetail];
}>();
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="460" @update:model-value="emit('update:modelValue', $event)">
    <v-card class="counter-dialog">
      <v-card-title>{{ props.title }}</v-card-title>
      <v-card-text>
        <CardTableCounterEditor
          :detail="props.detail"
          :target-type="props.targetType"
          :target-id="props.targetId"
          :counters="props.counters"
          :current-user-id="props.currentUserId"
          :initial-type="props.initialType ?? null"
          :initial-count="props.initialCount ?? null"
          @updated="emit('updated', $event)"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Закрыть</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.counter-dialog {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}
</style>
