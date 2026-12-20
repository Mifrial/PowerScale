<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';

const props = defineProps<{
  modelValue: boolean;
  detail: CardTableDetail;
  currentUserId: number | null;
  busy?: boolean;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  show: [cardIds: number[], targetSeatId: number | null, faceUp: boolean];
}>();

const selected = ref<number[]>([]);
const targetSeatId = ref(0);
const faceUp = ref(true);

const handCards = computed<CardInstanceView[]>(() =>
  cardTableViewService.getOwnZonesByKind(props.detail, props.currentUserId, 'hand').flatMap((zone) => zone.cards),
);
const targets = computed(() => cardTableViewService.getShowTargets(props.detail, props.currentUserId));
const targetItems = computed(() => [
  { title: 'Всем игрокам', value: 0 },
  ...targets.value.map((seat) => ({ title: `Стул ${seat.position}`, value: seat.id })),
]);
const canShow = computed(() => selected.value.length > 0 && !props.busy);

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return;
    selected.value = handCards.value.map((card) => card.id);
    targetSeatId.value = 0;
    faceUp.value = true;
  },
);

function cardName(card: CardInstanceView): string {
  return card.definition?.name ?? `Карта #${card.id}`;
}

function toggle(cardId: number): void {
  selected.value = selected.value.includes(cardId)
    ? selected.value.filter((id) => id !== cardId)
    : [...selected.value, cardId];
}

function submit(): void {
  if (!canShow.value) return;
  emit('show', selected.value, targetSeatId.value === 0 ? null : targetSeatId.value, faceUp.value);
}
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="520" @update:model-value="emit('update:modelValue', $event)">
    <v-card class="show-hand">
      <v-card-title>Показать руку</v-card-title>
      <v-card-text class="show-hand__body">
        <p class="show-hand__hint">Выберите карты, кому показать и лицом вверх или рубашкой вниз.</p>
        <div class="show-hand__cards">
          <button
            v-for="card in handCards"
            :key="card.id"
            type="button"
            class="show-hand__card"
            :class="{ 'show-hand__card--selected': selected.includes(card.id) }"
            @click="toggle(card.id)"
          >
            <i
              class="mdi"
              :class="selected.includes(card.id) ? 'mdi-checkbox-marked' : 'mdi-checkbox-blank-outline'"
              aria-hidden="true"
            />
            <span>{{ cardName(card) }}</span>
          </button>
          <p v-if="handCards.length === 0" class="show-hand__empty">В руке нет карт.</p>
        </div>
        <div class="show-hand__row">
          <v-select
            v-model="targetSeatId"
            :items="targetItems"
            item-title="title"
            item-value="value"
            label="Кому показать"
            density="compact"
            hide-details
          />
          <v-btn-toggle v-model="faceUp" mandatory density="compact" divided>
            <v-btn :value="true" size="small">В открытую</v-btn>
            <v-btn :value="false" size="small">Рубашкой</v-btn>
          </v-btn-toggle>
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Отмена</v-btn>
        <v-btn color="primary" :disabled="!canShow" @click="submit">Показать</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.show-hand {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}

.show-hand__body {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.show-hand__hint {
  margin: 0;
  color: rgba(231, 236, 232, 0.65);
  font-size: 12px;
}

.show-hand__cards {
  display: flex;
  flex-direction: column;
  gap: 4px;
  max-height: 40vh;
  overflow-y: auto;
}

.show-hand__card {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 6px 8px;
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 8px;
  background: rgba(0, 0, 0, 0.18);
  color: inherit;
  font-size: 13px;
  text-align: left;
  cursor: pointer;
}

.show-hand__card--selected {
  border-color: rgba(143, 211, 182, 0.55);
  background: rgba(143, 211, 182, 0.12);
}

.show-hand__empty {
  margin: 0;
  color: rgba(231, 236, 232, 0.5);
  font-size: 12px;
}

.show-hand__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}

.show-hand__row > :first-child {
  flex: 1 1 220px;
  min-width: 180px;
}
</style>
