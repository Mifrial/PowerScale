<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { isArrowDrag } from '@/modules/Cards/CardTable/Utils/Dom/isArrowDrag';
import CardTableCardTile from '@/modules/Cards/CardTable/Component/Board/CardTableCardTile.vue';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    zone: CardTableZone;
    currentUserId: number | null;
    readonly?: boolean;
  }>(),
  { readonly: false },
);

const emit = defineEmits<{
  preview: [card: CardInstanceView, zone: CardTableZone];
  action: [id: CardTableCardActionId, card: CardInstanceView, zone: CardTableZone];
  drop: [cardId: number, zoneId: number, dropIndex: number];
  pop: [stackZoneId: number, targetZoneId: number];
  stackToGraveyard: [stackZoneId: number, graveyardZoneId: number];
  view: [zone: CardTableZone];
}>();

const popDialogOpen = ref(false);
const graveyardDialogOpen = ref(false);
const popTargetId = ref<number | null>(null);
const graveyardId = ref<number | null>(null);
const title = computed(() => cardTablePresentationService.getZoneTitle(props.zone));
const count = computed(() => cardTableBoardService.getZoneDisplayCount(props.zone));
const topCard = computed(() => cardTableBoardService.getPileTopCard(props.zone));
const popTargets = computed(() =>
  cardTableBoardService.getValidPopTargets(props.detail, props.zone, props.currentUserId),
);
const graveyardTargets = computed(() =>
  cardTableBoardService.getValidStackGraveyardTargets(props.detail, props.zone, props.currentUserId),
);
const canDrop = computed(() => cardTableBoardService.canDropOnZone(props.detail, props.zone, props.currentUserId));
const dragOver = ref(false);
const hasControls = computed(
  () => !props.readonly && (popTargets.value.length > 0 || graveyardTargets.value.length > 0),
);

watch(
  popTargets,
  (targets) => {
    if (!targets.some((target) => target.id === popTargetId.value)) popTargetId.value = targets[0]?.id ?? null;
  },
  { immediate: true },
);

watch(
  graveyardTargets,
  (targets) => {
    if (!targets.some((target) => target.id === graveyardId.value)) graveyardId.value = targets[0]?.id ?? null;
  },
  { immediate: true },
);

function onDragOver(event: DragEvent): void {
  if (isArrowDrag(event)) return;
  if (!canDrop.value) return;
  event.preventDefault();
  dragOver.value = true;
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
}

function onDragLeave(event: DragEvent): void {
  const element = event.currentTarget;
  const related = event.relatedTarget;
  if (element instanceof Node && related instanceof Node && element.contains(related)) return;
  dragOver.value = false;
}

function onDrop(event: DragEvent): void {
  dragOver.value = false;
  if (isArrowDrag(event)) return;
  if (!canDrop.value) return;
  event.preventDefault();
  const raw = event.dataTransfer?.getData(CARD_TABLE_BOARD.cardDataMime) ?? '';
  const cardId = Number(raw);
  if (!Number.isInteger(cardId) || cardId <= 0) return;
  emit('drop', cardId, props.zone.id, 0);
}

function onCardAction(id: CardTableCardActionId, card: CardInstanceView, zone: CardTableZone): void {
  if (id === 'popFromStack') {
    popDialogOpen.value = true;

    return;
  }
  if (id === 'stackToGraveyard') {
    graveyardDialogOpen.value = true;

    return;
  }
  emit('action', id, card, zone);
}

function confirmPop(): void {
  if (popTargetId.value === null) return;
  popDialogOpen.value = false;
  emit('pop', props.zone.id, popTargetId.value);
}

function confirmGraveyard(): void {
  if (graveyardId.value === null) return;
  graveyardDialogOpen.value = false;
  emit('stackToGraveyard', props.zone.id, graveyardId.value);
}
</script>

<template>
  <section
    class="stack"
    :class="{ 'stack--drop': canDrop && dragOver }"
    @dragover="onDragOver"
    @dragleave="onDragLeave"
    @drop="onDrop"
  >
    <header class="stack__header">
      <span class="stack__title">{{ title }}</span>
      <span class="stack__count">{{ count }}</span>
      <v-btn
        v-if="count > 0"
        icon="mdi-eye-outline"
        size="x-small"
        variant="text"
        density="comfortable"
        title="Просмотреть стек"
        aria-label="Просмотреть стек"
        @click="emit('view', props.zone)"
      />
    </header>

    <div class="stack__top">
      <CardTableCardTile
        v-if="topCard"
        :detail="props.detail"
        :zone="props.zone"
        :card="topCard"
        :current-user-id="props.currentUserId"
        size="compact"
        :readonly="props.readonly"
        @preview="(card, zone) => emit('preview', card, zone)"
        @action="onCardAction"
      />
      <div v-else class="stack__empty">{{ cardTablePresentationService.getStackEmptyLabel() }}</div>
    </div>

    <div v-if="hasControls" class="stack__controls">
      <v-btn
        v-if="popTargets.length > 0"
        size="small"
        variant="tonal"
        prepend-icon="mdi-minus-box-outline"
        @click="popDialogOpen = true"
      >
        Снять верх
      </v-btn>
      <v-btn
        v-if="graveyardTargets.length > 0"
        size="small"
        variant="tonal"
        prepend-icon="mdi-delete-outline"
        @click="graveyardDialogOpen = true"
      >
        В кладбище
      </v-btn>
    </div>

    <v-dialog v-model="popDialogOpen" max-width="380">
      <v-card class="stack-dialog">
        <v-card-title>Снять верх стека</v-card-title>
        <v-card-text>
          <v-select
            v-model="popTargetId"
            :items="popTargets"
            item-title="title"
            item-value="id"
            label="Куда"
            density="compact"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="popDialogOpen = false">Отмена</v-btn>
          <v-btn color="primary" :disabled="popTargetId === null" @click="confirmPop">Снять</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="graveyardDialogOpen" max-width="380">
      <v-card class="stack-dialog">
        <v-card-title>Стек в кладбище</v-card-title>
        <v-card-text>
          <v-select
            v-model="graveyardId"
            :items="graveyardTargets"
            item-title="title"
            item-value="id"
            label="Кладбище"
            density="compact"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="graveyardDialogOpen = false">Отмена</v-btn>
          <v-btn color="primary" :disabled="graveyardId === null" @click="confirmGraveyard">Сбросить</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </section>
</template>

<style scoped>
.stack {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
  max-width: 100%;
  padding: 6px;
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.03);
}

.stack--drop {
  border-color: rgba(143, 211, 182, 0.5);
  background: rgba(143, 211, 182, 0.07);
}

.stack__header {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
}

.stack__title {
  overflow: hidden;
  flex: 1;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.03em;
  text-overflow: ellipsis;
  text-transform: uppercase;
  white-space: nowrap;
}

.stack__count {
  padding: 0 6px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.12);
  font-size: 11px;
  font-weight: 700;
}

.stack__top {
  display: flex;
  justify-content: center;
  min-height: 60px;
}

.stack__empty {
  align-self: center;
  color: rgba(231, 236, 232, 0.5);
  font-size: 12px;
}

.stack__controls {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.stack-dialog {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}
</style>
