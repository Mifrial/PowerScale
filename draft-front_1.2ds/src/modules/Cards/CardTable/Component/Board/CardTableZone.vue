<script setup lang="ts">
import { computed, ref } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import CardTableCard from '@/modules/Cards/CardTable/Component/Board/CardTableCard.vue';
import CardTableCounterEditor from '@/modules/Cards/CardTable/Component/Board/CardTableCounterEditor.vue';

const props = defineProps<{
  detail: CardTableDetail;
  zone: CardTableZone;
  currentUserId: number | null;
}>();

const cardsContainer = ref<HTMLDivElement | null>(null);

const emit = defineEmits<{
  drop: [cardId: number, targetZoneId: number, dropIndex: number];
  shuffle: [zone: CardTableZone];
  draw: [zone: CardTableZone];
  deal: [zone: CardTableZone];
  rotate: [card: CardInstanceView];
  flip: [card: CardInstanceView];
  transfer: [card: CardInstanceView];
  updated: [detail: CardTableDetail];
}>();

const mySeatId = computed(() => cardTableViewService.getMySeatId(props.detail, props.currentUserId));
const ownHandZone = computed(() => cardTableCommandService.getOwnHandZone(props.detail, mySeatId.value));
const canShuffle = computed(() => cardTableViewService.canShuffle(props.detail, props.zone, props.currentUserId));
const canDraw = computed(
  () =>
    ownHandZone.value !== null &&
    cardTableViewService.canDraw(props.detail, props.zone, ownHandZone.value, props.currentUserId),
);
const canDeal = computed(() => {
  if (mySeatId.value === null) return false;

  return cardTableCommandService
    .getTargetHands(props.detail, mySeatId.value)
    .some((target) => cardTableViewService.canDealShared(props.detail, props.zone, target.zone, props.currentUserId));
});
const canDrop = computed(
  () =>
    props.detail.table.status === 'running' &&
    mySeatId.value !== null &&
    !props.zone.hidden &&
    (props.zone.seatId === null || props.zone.seatId === mySeatId.value),
);
const canEditCounter = computed(() =>
  cardTableViewService.canEditCounter(props.detail, 'zone', props.zone.id, props.currentUserId),
);

function onDragOver(event: DragEvent): void {
  if (!canDrop.value) return;
  event.preventDefault();
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
}

function computeDropIndex(event: DragEvent): number {
  const container = cardsContainer.value;
  if (!container) return props.zone.cards.length;
  const items = Array.from(container.querySelectorAll<HTMLElement>('.table-card'));
  for (let index = 0; index < items.length; index += 1) {
    const rect = items[index]?.getBoundingClientRect();
    if (!rect) continue;
    if (event.clientY < rect.top) return index;
    if (event.clientY <= rect.bottom && event.clientX < rect.left + rect.width / 2) return index;
  }

  return props.zone.cards.length;
}

function onDrop(event: DragEvent): void {
  if (!canDrop.value) return;
  event.preventDefault();
  const raw = event.dataTransfer?.getData('text/card-id') ?? '';
  const cardId = Number(raw);
  if (!Number.isInteger(cardId) || cardId <= 0) return;
  emit('drop', cardId, props.zone.id, computeDropIndex(event));
}
</script>

<template>
  <div
    class="table-zone"
    :class="{ 'table-zone--drop': canDrop, 'table-zone--hidden': props.zone.hidden }"
    @dragover="onDragOver"
    @drop="onDrop"
  >
    <div class="d-flex align-center ga-2 mb-1">
      <span class="text-subtitle-2">{{ props.zone.title || props.zone.code }}</span>
      <v-chip size="x-small" variant="tonal">{{ props.zone.count }}</v-chip>
      <v-chip v-if="props.zone.hidden" size="x-small" variant="outlined">скрыто</v-chip>
      <v-spacer />
      <v-btn v-if="canShuffle" size="x-small" variant="text" @click="emit('shuffle', props.zone)">Перемешать</v-btn>
      <v-btn v-if="canDraw" size="x-small" variant="text" @click="emit('draw', props.zone)">Взять верх</v-btn>
      <v-btn v-if="canDeal" size="x-small" variant="text" @click="emit('deal', props.zone)">Раздать</v-btn>
    </div>
    <div v-if="props.zone.hidden" class="text-caption text-medium-emphasis">
      Закрытая зона: карт {{ props.zone.count }}
    </div>
    <div v-else>
      <div v-if="props.zone.counters.length > 0 || canEditCounter" class="mb-2">
        <CardTableCounterEditor
          :detail="props.detail"
          target-type="zone"
          :target-id="props.zone.id"
          :counters="props.zone.counters"
          :current-user-id="props.currentUserId"
          @updated="emit('updated', $event)"
        />
      </div>
      <div ref="cardsContainer" class="table-zone__cards">
        <CardTableCard
          v-for="card in props.zone.cards"
          :key="card.id"
          :detail="props.detail"
          :zone="props.zone"
          :card="card"
          :current-user-id="props.currentUserId"
          @rotate="emit('rotate', $event)"
          @flip="emit('flip', $event)"
          @transfer="emit('transfer', $event)"
          @updated="emit('updated', $event)"
        />
        <span v-if="props.zone.cards.length === 0" class="text-caption text-medium-emphasis">Пусто</span>
      </div>
    </div>
  </div>
</template>

<style scoped>
.table-zone {
  border: 1px dashed rgba(128, 128, 128, 0.35);
  border-radius: 8px;
  padding: 8px;
  min-height: 90px;
}

.table-zone--drop {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.04);
}

.table-zone--hidden {
  opacity: 0.85;
}

.table-zone__cards {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: flex-start;
}
</style>
