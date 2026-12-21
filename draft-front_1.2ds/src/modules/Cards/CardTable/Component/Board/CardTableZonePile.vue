<script setup lang="ts">
import { computed, inject, ref } from 'vue';
import type { CSSProperties } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableZoneActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneActionId';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';
import { CARD_TABLE_ZONE_PREVIEW_KEY } from '@/modules/Cards/CardTable/Constant/CardTableZonePreviewKey';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { isArrowDrag } from '@/modules/Cards/CardTable/Utils/Dom/isArrowDrag';
import CardTableCardBack from '@/modules/Cards/CardTable/Component/Board/CardTableCardBack.vue';
import CardTableCardTile from '@/modules/Cards/CardTable/Component/Board/CardTableCardTile.vue';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    zone: CardTableZone;
    currentUserId: number | null;
    variant?: 'active' | 'opponent' | 'table';
    orientation?: 'portrait' | 'landscape';
    readonly?: boolean;
    switchZones?: CardTableZone[];
  }>(),
  {
    variant: 'active',
    orientation: 'portrait',
    readonly: false,
    switchZones: undefined,
  },
);

const emit = defineEmits<{
  preview: [card: CardInstanceView, zone: CardTableZone];
  zoneAction: [id: CardTableZoneActionId, zone: CardTableZone];
  drawMany: [count: number, zone: CardTableZone];
  drop: [cardId: number, zoneId: number, dropIndex: number];
  switchZone: [zone: CardTableZone];
}>();

const title = computed(() => cardTablePresentationService.getZoneTitle(props.zone));
const count = computed(() => cardTableBoardService.getZoneDisplayCount(props.zone));
const topCard = computed(() => cardTableBoardService.getPileTopCard(props.zone));
const isTopFaceVisible = computed(
  () =>
    props.zone.kind !== 'deck' &&
    topCard.value !== null &&
    cardTableBoardService.isCardFaceVisible(props.zone, topCard.value),
);
const layers = computed(() => Math.min(count.value, CARD_TABLE_BOARD.maxPileLayers));
const actions = computed(() => cardTableBoardService.getZoneActions(props.detail, props.zone, props.currentUserId));
const primaryAction = computed<CardTableZoneActionId>(() => {
  const ids = actions.value.map((action) => action.id);
  if (props.zone.kind === 'deck') {
    if (ids.includes('draw')) return 'draw';
    if (ids.includes('deal')) return 'deal';
  }

  return 'view';
});
const drawHintVisible = computed(() => props.zone.kind === 'deck' && primaryAction.value === 'draw');
// Кладбище и изгнание листаются зоной: верхняя карта не должна открывать одиночный preview.
const topOpensZone = computed(() => props.zone.kind === 'graveyard' || props.zone.kind === 'exile');
const canDrop = computed(() => cardTableBoardService.canDropOnZone(props.detail, props.zone, props.currentUserId));
const canSwitch = computed(() => (props.switchZones?.length ?? 0) > 0);
const dragOver = ref(false);
const pileMenuOpen = ref(false);
const drawOpen = ref(false);
const drawCount = ref(1);
const zonePreview = inject(CARD_TABLE_ZONE_PREVIEW_KEY, null);
const style = computed(
  () =>
    ({
      '--pile-width': `${
        props.orientation === 'landscape' ? CARD_TABLE_BOARD.cornerPileWidth : CARD_TABLE_BOARD.tileWidths.compact
      }px`,
    }) as CSSProperties,
);

function zoneOptionTitle(zone: CardTableZone): string {
  return `${cardTablePresentationService.getZoneTitle(zone)} · ${cardTableBoardService.getZoneDisplayCount(zone)}`;
}

function zoneIcon(id: CardTableZoneActionId): string {
  return CARD_TABLE_BOARD.zoneActionIcons[id];
}

function onPrimary(): void {
  emit('zoneAction', primaryAction.value, props.zone);
}

function onZoneAction(id: CardTableZoneActionId): void {
  if (id === 'drawMany') {
    drawCount.value = Math.min(2, Math.max(1, props.zone.count));
    drawOpen.value = true;

    return;
  }
  emit('zoneAction', id, props.zone);
}

function confirmDraw(): void {
  const count = Math.max(1, Math.min(props.zone.count, Math.trunc(drawCount.value) || 1));
  drawOpen.value = false;
  emit('drawMany', count, props.zone);
}

function onTopCard(card: CardInstanceView): void {
  if (topOpensZone.value) {
    emit('zoneAction', 'view', props.zone);

    return;
  }
  emit('preview', card, props.zone);
}

function onContextMenu(event: MouseEvent): void {
  if (props.readonly || actions.value.length <= 1) return;
  event.preventDefault();
  pileMenuOpen.value = true;
}

function onPreviewEnter(): void {
  if (props.zone.kind !== 'deck' || !drawHintVisible.value || count.value === 0) return;
  zonePreview?.hoverBack(props.zone);
}

function onPreviewLeave(): void {
  if (props.zone.kind !== 'deck') return;
  zonePreview?.leave(props.zone);
}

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
  emit('drop', cardId, props.zone.id, props.zone.kind === 'deck' ? 0 : props.zone.cards.length);
}
</script>

<template>
  <div
    class="pile"
    :class="[
      `pile--${props.variant}`,
      `pile--${props.orientation}`,
      { 'pile--drop': canDrop && dragOver, 'pile--drawable': drawHintVisible },
    ]"
    :style="style"
    @mouseenter="onPreviewEnter"
    @mouseleave="onPreviewLeave"
    @contextmenu="onContextMenu"
    @dragover="onDragOver"
    @dragleave="onDragLeave"
    @drop="onDrop"
  >
    <div class="pile__visual" :class="{ 'pile__visual--empty': count === 0 }">
      <span class="pile__count" :title="`${title}: ${count}`">{{ count }}</span>
      <div class="pile__card">
        <div
          v-for="index in layers"
          :key="index"
          class="pile__layer"
          :style="{ '--layer-index': index }"
          aria-hidden="true"
        />
        <div v-if="count > 0 && isTopFaceVisible && topCard" class="pile__top">
          <CardTableCardTile
            :detail="props.detail"
            :zone="props.zone"
            :card="topCard"
            :current-user-id="props.currentUserId"
            size="compact"
            :show-menu="false"
            :readonly="props.readonly"
            @preview="onTopCard"
          />
        </div>
        <button
          v-else-if="count > 0"
          type="button"
          class="pile__top pile__top--button"
          :title="title"
          :aria-label="title"
          @click="onPrimary"
        >
          <CardTableCardBack size="compact" />
        </button>
        <button v-else type="button" class="pile__empty-slot" :title="title" :aria-label="title" @click="onPrimary" />
      </div>

      <span v-if="drawHintVisible" class="pile__hover-hint" aria-hidden="true">
        <i class="mdi mdi-cards-outline" />
      </span>

      <div class="pile__bar">
        <v-menu v-if="canSwitch" location="top start">
          <template #activator="{ props: activatorProps }">
            <button
              v-bind="activatorProps"
              type="button"
              class="pile__main pile__main--switch"
              :title="`${title} · ${count} — показать другую зону`"
            >
              <span class="pile__title">{{ title }}</span>
              <i class="mdi mdi-chevron-down" aria-hidden="true" />
            </button>
          </template>
          <v-list density="compact" class="pile__menu">
            <v-list-item
              v-for="zone in props.switchZones"
              :key="zone.id"
              :title="zoneOptionTitle(zone)"
              :active="zone.id === props.zone.id"
              @click="emit('switchZone', zone)"
            />
          </v-list>
        </v-menu>
        <button v-else type="button" class="pile__main" :title="title" @click="onPrimary">
          <span class="pile__title">{{ title }}</span>
        </button>
      </div>

      <span v-if="!props.readonly && actions.length > 1" class="pile__menu-anchor">
        <v-menu v-model="pileMenuOpen" location="bottom end">
          <template #activator="{ props: activatorProps }">
            <v-btn
              v-bind="activatorProps"
              icon="mdi-dots-horizontal"
              size="x-small"
              variant="text"
              density="comfortable"
              :title="`Действия зоны: ${title}`"
              :aria-label="`Действия зоны: ${title}`"
            />
          </template>
          <v-list density="compact" class="pile__menu">
            <v-list-item
              v-for="action in actions"
              :key="action.id"
              :prepend-icon="zoneIcon(action.id)"
              :title="action.label"
              @click="onZoneAction(action.id)"
            />
          </v-list>
        </v-menu>
      </span>
    </div>

    <div v-if="props.zone.counters.length > 0" class="pile__counters">
      <span v-for="counter in props.zone.counters" :key="counter.type" class="pile__counter">
        {{ cardTablePresentationService.getCounterTypeLabel(props.detail.manifest, counter.type) }}
        {{ counter.count }}
      </span>
    </div>

    <v-dialog v-model="drawOpen" max-width="320">
      <v-card class="pile-dialog">
        <v-card-title>Взять карты</v-card-title>
        <v-card-text>
          <v-text-field
            v-model.number="drawCount"
            type="number"
            min="1"
            :max="props.zone.count"
            label="Сколько карт"
            density="compact"
            hide-details
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="drawOpen = false">Отмена</v-btn>
          <v-btn color="primary" @click="confirmDraw">Взять</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.pile {
  display: flex;
  flex: 0 0 auto;
  flex-direction: column;
  gap: 4px;
  width: var(--pile-width);
  min-width: 0;
  padding: 0;
  border: 0;
  border-radius: 10px;
}

.pile--drop {
  outline: 1px solid rgba(143, 211, 182, 0.45);
  outline-offset: 2px;
  background: rgba(143, 211, 182, 0.06);
}

.pile__visual {
  position: relative;
  display: flex;
  align-items: stretch;
  justify-content: center;
  width: var(--pile-width);
  aspect-ratio: 63 / 88;
  min-height: 0;
}

.pile__card {
  position: absolute;
  inset: 0;
}

.pile__layer {
  position: absolute;
  inset: 0;
  border: 2px solid #415a77;
  border-radius: 8px;
  background: repeating-linear-gradient(45deg, #1b263b, #1b263b 8px, #274060 8px, #274060 16px);
  opacity: 0.9;
  transform: translateY(calc((var(--layer-index) - 1) * -2px));
}

.pile__top {
  position: relative;
  z-index: 2;
  width: 100%;
}

.pile__top--button {
  display: inline-flex;
  padding: 0;
  border: 0;
  background: transparent;
  cursor: pointer;
}

.pile__top--button :deep(.card-back) {
  width: 100%;
}

.pile__empty-slot {
  display: block;
  width: 100%;
  height: 100%;
  border: 1px dashed rgba(231, 236, 232, 0.3);
  border-radius: 8px;
  background: transparent;
  cursor: pointer;
}

.pile__hover-hint {
  position: absolute;
  inset: 0;
  z-index: 2;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 8px;
  background: rgba(10, 14, 12, 0.28);
  color: rgba(255, 255, 255, 0.78);
  font-size: 36px;
  opacity: 0;
  pointer-events: none;
  transition: opacity 0.12s ease;
}

.pile--drawable:hover .pile__hover-hint {
  opacity: 1;
}

.pile--drawable:hover .pile__visual {
  border-radius: 8px;
  box-shadow: 0 0 0 2px rgba(143, 211, 182, 0.55);
}

.pile__bar {
  position: absolute;
  right: 2px;
  bottom: 2px;
  left: 2px;
  z-index: 3;
  display: flex;
  align-items: center;
  gap: 2px;
  min-width: 0;
}

.pile__main {
  display: flex;
  flex: 1;
  align-items: center;
  gap: 4px;
  min-width: 0;
  padding: 3px 6px;
  border: 1px solid rgba(255, 255, 255, 0.14);
  border-radius: 7px;
  background: rgba(10, 14, 12, 0.82);
  color: inherit;
  font-size: 12px;
  text-align: left;
  cursor: pointer;
  backdrop-filter: blur(2px);
}

.pile__main:focus-visible {
  outline: 2px solid #8fd3b6;
  outline-offset: 1px;
}

.pile__title {
  overflow: hidden;
  flex: 1;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pile__count {
  position: absolute;
  top: 2px;
  left: 2px;
  z-index: 4;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 18px;
  min-height: 18px;
  padding: 0 5px;
  border: 1px solid rgba(255, 255, 255, 0.18);
  border-radius: 999px;
  background: rgba(10, 14, 12, 0.82);
  font-size: 11px;
  font-weight: 700;
  pointer-events: none;
}

.pile__menu-anchor {
  position: absolute;
  top: 2px;
  right: 2px;
  z-index: 4;
  display: inline-flex;
  border-radius: 999px;
  background: rgba(10, 14, 12, 0.75);
}

.pile__counters {
  display: flex;
  flex-wrap: wrap;
  gap: 2px;
}

.pile__counter {
  padding: 0 5px;
  border: 1px solid rgba(198, 161, 91, 0.5);
  border-radius: 999px;
  color: #f0d9a8;
  font-size: 10px;
  font-weight: 700;
}

.pile--opponent .pile__main {
  font-size: 11px;
}

.pile__menu {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: #1d2522;
  color: #e7ece8;
}

.pile--landscape .pile__visual {
  aspect-ratio: 88 / 63;
}

.pile--landscape .pile__card {
  top: 50%;
  left: 50%;
  width: calc(var(--pile-width) * 63 / 88);
  height: var(--pile-width);
  transform: translate(-50%, -50%) rotate(90deg);
}

.pile--landscape .pile__card :deep(.card-tile) {
  width: 100%;
  min-width: 0;
}

.pile--landscape .pile__card :deep(.card-tile__name),
.pile--landscape .pile__card :deep(.card-tile__footer),
.pile--landscape .pile__card :deep(.card-tile__center),
.pile--landscape .pile__card :deep(.card-tile__menu) {
  display: none;
}

.pile--landscape .pile__main {
  justify-content: flex-start;
  padding: 1px 4px;
  font-size: 10px;
}

.pile--landscape .pile__count {
  transform: scale(0.72);
  transform-origin: top left;
}

.pile--landscape .pile__menu-anchor {
  transform: scale(0.72);
  transform-origin: top right;
}
</style>
