<script setup lang="ts">
import { computed } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableMoveTarget } from '@/modules/Cards/CardTable/Dto/Board/CardTableMoveTarget';

const props = defineProps<{
  modelValue: boolean;
  detail: CardTableDetail;
  card: CardInstanceView | null;
  zone: CardTableZone | null;
  targets: CardTableMoveTarget[];
  title: string;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  select: [target: CardTableMoveTarget];
}>();

const groups = computed(() => {
  const map = new Map<string, CardTableMoveTarget[]>();
  props.targets.forEach((target) => {
    const key = target.seat === null ? 'Общие зоны' : `Стул ${target.seat.position}`;
    const items = map.get(key) ?? [];
    items.push(target);
    map.set(key, items);
  });

  return [...map.entries()].map(([title, items]) => ({ title, items }));
});

function select(target: CardTableMoveTarget): void {
  emit('select', target);
  emit('update:modelValue', false);
}
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="460" @update:model-value="emit('update:modelValue', $event)">
    <v-card class="move-dialog">
      <v-card-title>{{ props.title }}</v-card-title>
      <v-card-subtitle v-if="props.card">
        {{ props.card.definition?.name ?? `Карта #${props.card.id}` }}
        <template v-if="props.zone"> · {{ props.zone.title || props.zone.code }}</template>
      </v-card-subtitle>
      <v-card-text class="move-dialog__body">
        <template v-if="groups.length > 0">
          <template v-for="group in groups" :key="group.title">
            <div class="move-dialog__group">{{ group.title }}</div>
            <v-btn
              v-for="target in group.items"
              :key="target.zone.id"
              variant="tonal"
              class="move-dialog__target"
              @click="select(target)"
            >
              <span class="move-dialog__label">{{ target.label }}</span>
              <span class="move-dialog__count">{{ target.zone.count }}</span>
              <span v-if="target.useStackPush" class="move-dialog__hint">на верх стека</span>
            </v-btn>
          </template>
        </template>
        <p v-else class="move-dialog__empty">Нет допустимых целей для перемещения.</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Отмена</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.move-dialog {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}

.move-dialog__body {
  display: flex;
  flex-direction: column;
  gap: 4px;
  max-height: 55vh;
  overflow: auto;
}

.move-dialog__group {
  margin-top: 6px;
  color: rgba(231, 236, 232, 0.6);
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.move-dialog__target {
  justify-content: flex-start;
  text-transform: none;
}

.move-dialog__label {
  overflow: hidden;
  flex: 1;
  text-align: left;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.move-dialog__count {
  padding: 0 6px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.14);
  font-size: 11px;
}

.move-dialog__hint {
  color: rgba(231, 236, 232, 0.6);
  font-size: 10px;
}

.move-dialog__empty {
  margin: 0;
  color: rgba(231, 236, 232, 0.6);
  font-size: 13px;
}
</style>
