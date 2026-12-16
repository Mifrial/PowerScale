<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import CardTableCard from '@/modules/Cards/CardTable/Component/Board/CardTableCard.vue';
import CardTableCounterEditor from '@/modules/Cards/CardTable/Component/Board/CardTableCounterEditor.vue';

const props = defineProps<{
  detail: CardTableDetail;
  zone: CardTableZone;
  currentUserId: number | null;
}>();

const emit = defineEmits<{
  push: [cardId: number, stackZoneId: number];
  pop: [stackZoneId: number, targetZoneId: number];
  stackToGraveyard: [stackZoneId: number, graveyardZoneId: number];
  rotate: [card: CardInstanceView];
  flip: [card: CardInstanceView];
  transfer: [card: CardInstanceView];
  updated: [detail: CardTableDetail];
}>();

const popTargetId = ref<number | null>(null);
const graveyardId = ref<number | null>(null);
const topCard = computed(() => cardTableViewService.getStackTop(props.zone));
const canEditCounter = computed(() =>
  cardTableViewService.canEditCounter(props.detail, 'zone', props.zone.id, props.currentUserId),
);
const targetOptions = computed(() =>
  props.detail.zones.filter(
    (zone) =>
      zone.id !== props.zone.id &&
      !zone.hidden &&
      cardTableViewService.canUseZone(props.detail, zone, props.currentUserId),
  ),
);
const graveyardOptions = computed(() =>
  props.detail.zones.filter(
    (zone) =>
      zone.kind === 'graveyard' &&
      cardTableViewService.canStackToGraveyard(props.detail, props.zone, zone, props.currentUserId),
  ),
);
const canPop = computed(() => {
  if (popTargetId.value === null) return false;
  const target = props.detail.zones.find((zone) => zone.id === popTargetId.value);
  if (!target) return false;

  return cardTableViewService.canPopFromStack(props.detail, props.zone, target, props.currentUserId);
});
const canClear = computed(() => {
  if (graveyardId.value === null) return false;
  const graveyard = props.detail.zones.find((zone) => zone.id === graveyardId.value);
  if (!graveyard) return false;

  return cardTableViewService.canStackToGraveyard(props.detail, props.zone, graveyard, props.currentUserId);
});

watch(
  targetOptions,
  (options) => {
    if (!options.some((option) => option.id === popTargetId.value)) {
      popTargetId.value = options[0]?.id ?? null;
    }
  },
  { immediate: true },
);

watch(
  graveyardOptions,
  (options) => {
    if (!options.some((option) => option.id === graveyardId.value)) {
      graveyardId.value = options[0]?.id ?? null;
    }
  },
  { immediate: true },
);

function onDragOver(event: DragEvent): void {
  if (props.detail.table.status !== 'running') return;
  event.preventDefault();
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
}

function onDrop(event: DragEvent): void {
  if (props.detail.table.status !== 'running') return;
  event.preventDefault();
  const raw = event.dataTransfer?.getData('text/card-id') ?? '';
  const cardId = Number(raw);
  if (!Number.isInteger(cardId) || cardId <= 0) return;
  emit('push', cardId, props.zone.id);
}

function popTop(): void {
  if (popTargetId.value !== null) emit('pop', props.zone.id, popTargetId.value);
}

function clearToGraveyard(): void {
  if (graveyardId.value !== null) emit('stackToGraveyard', props.zone.id, graveyardId.value);
}
</script>

<template>
  <div class="stack-zone" @dragover="onDragOver" @drop="onDrop">
    <div class="d-flex align-center ga-2 mb-1">
      <span class="text-subtitle-2">{{ props.zone.title || props.zone.code }}</span>
      <v-chip size="x-small" variant="tonal">{{ props.zone.count }}</v-chip>
      <v-chip v-if="props.zone.hidden" size="x-small" variant="outlined">скрыто</v-chip>
    </div>
    <div v-if="props.zone.hidden" class="text-caption text-medium-emphasis">
      Закрытая зона: карт {{ props.zone.count }}
    </div>
    <div v-else class="d-flex flex-column ga-2">
      <div v-if="props.zone.counters.length > 0 || canEditCounter" class="d-flex flex-wrap ga-1">
        <CardTableCounterEditor
          :detail="props.detail"
          target-type="zone"
          :target-id="props.zone.id"
          :counters="props.zone.counters"
          :current-user-id="props.currentUserId"
          @updated="emit('updated', $event)"
        />
      </div>
      <div class="stack-zone__cards">
        <div
          v-for="card in props.zone.cards"
          :key="card.id"
          class="stack-zone__card"
          :class="{ 'stack-zone__card--top': topCard?.id === card.id }"
        >
          <CardTableCard
            :detail="props.detail"
            :zone="props.zone"
            :card="card"
            :current-user-id="props.currentUserId"
            :drag-disabled="topCard?.id !== card.id"
            @rotate="emit('rotate', $event)"
            @flip="emit('flip', $event)"
            @transfer="emit('transfer', $event)"
            @updated="emit('updated', $event)"
          />
          <v-chip v-if="topCard?.id === card.id" size="x-small" color="primary" variant="tonal">Верх</v-chip>
        </div>
        <span v-if="props.zone.cards.length === 0" class="text-caption text-medium-emphasis">Пусто</span>
      </div>
      <div class="d-flex flex-wrap align-center ga-2">
        <v-select
          v-model="popTargetId"
          :items="targetOptions"
          item-title="title"
          item-value="id"
          label="Снять верх в…"
          density="compact"
          hide-details
          style="max-width: 200px"
        />
        <v-btn size="small" variant="tonal" :disabled="!canPop" @click="popTop">Снять верх</v-btn>
        <v-select
          v-model="graveyardId"
          :items="graveyardOptions"
          item-title="title"
          item-value="id"
          label="Кладбище"
          density="compact"
          hide-details
          style="max-width: 200px"
        />
        <v-btn size="small" variant="tonal" :disabled="!canClear" @click="clearToGraveyard">
          Из стека в кладбище
        </v-btn>
      </div>
    </div>
  </div>
</template>

<style scoped>
.stack-zone {
  border: 1px dashed rgba(128, 128, 128, 0.35);
  border-radius: 8px;
  padding: 8px;
  min-height: 90px;
}

.stack-zone__cards {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: flex-start;
}

.stack-zone__card {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 2px;
}

.stack-zone__card--top {
  outline: 2px solid rgb(var(--v-theme-primary));
  border-radius: 8px;
  padding: 2px;
}
</style>
