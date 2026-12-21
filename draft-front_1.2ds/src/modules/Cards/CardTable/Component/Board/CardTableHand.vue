<script setup lang="ts">
import { inject, ref } from 'vue';
import type { ComponentPublicInstance } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';
import { CARD_TABLE_HAND_PREVIEW_KEY } from '@/modules/Cards/CardTable/Constant/CardTableHandPreviewKey';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { findDropIndex } from '@/modules/Cards/CardTable/Utils/Dom/findDropIndex';
import { isArrowDrag } from '@/modules/Cards/CardTable/Utils/Dom/isArrowDrag';
import CardTableCardTile from '@/modules/Cards/CardTable/Component/Board/CardTableCardTile.vue';
import CardTableCardBack from '@/modules/Cards/CardTable/Component/Board/CardTableCardBack.vue';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    zones: CardTableZone[];
    currentUserId: number | null;
    readonly?: boolean;
  }>(),
  { readonly: false },
);

const emit = defineEmits<{
  preview: [card: CardInstanceView, zone: CardTableZone];
  action: [id: CardTableCardActionId, card: CardInstanceView, zone: CardTableZone];
  drop: [cardId: number, zoneId: number, dropIndex: number];
}>();

const containers = new Map<number, HTMLElement>();
const dragOverZoneIds = ref<number[]>([]);
const handPreview = inject(CARD_TABLE_HAND_PREVIEW_KEY, null);
const dragActive = ref(false);

function onCardHover(card: CardInstanceView, zone: CardTableZone): void {
  if (dragActive.value) return;
  handPreview?.hover(card, zone);
}

function onCardLeave(card: CardInstanceView): void {
  if (dragActive.value) return;
  handPreview?.leave(card);
}

function onCardDragStart(): void {
  dragActive.value = true;
  handPreview?.dragStart();
}

function setCardsRef(zoneId: number, element: Element | ComponentPublicInstance | null): void {
  if (element instanceof HTMLElement) containers.set(zoneId, element);
  else containers.delete(zoneId);
}

function canDrop(zone: CardTableZone): boolean {
  return !props.readonly && cardTableBoardService.canDropOnZone(props.detail, zone, props.currentUserId);
}

function isDragOver(zoneId: number): boolean {
  return dragOverZoneIds.value.includes(zoneId);
}

function setDragOver(zoneId: number, active: boolean): void {
  const has = dragOverZoneIds.value.includes(zoneId);
  if (active === has) return;
  dragOverZoneIds.value = active
    ? [...dragOverZoneIds.value, zoneId]
    : dragOverZoneIds.value.filter((id) => id !== zoneId);
}

function onDragOver(event: DragEvent, zone: CardTableZone): void {
  if (isArrowDrag(event)) return;
  if (!canDrop(zone)) return;
  event.preventDefault();
  setDragOver(zone.id, true);
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
}

function onDragLeave(event: DragEvent, zone: CardTableZone): void {
  const element = event.currentTarget;
  const related = event.relatedTarget;
  if (element instanceof Node && related instanceof Node && element.contains(related)) return;
  setDragOver(zone.id, false);
}

function onDrop(event: DragEvent, zone: CardTableZone): void {
  setDragOver(zone.id, false);
  if (isArrowDrag(event)) return;
  if (!canDrop(zone)) return;
  event.preventDefault();
  const raw = event.dataTransfer?.getData(CARD_TABLE_BOARD.cardDataMime) ?? '';
  const cardId = Number(raw);
  if (!Number.isInteger(cardId) || cardId <= 0) return;
  const dropIndex = findDropIndex(event, containers.get(zone.id) ?? null, '.card-tile');
  emit('drop', cardId, zone.id, dropIndex);
}

function extraBacks(zone: CardTableZone): number {
  return Math.min(Math.max(0, zone.count - zone.cards.length), CARD_TABLE_BOARD.maxOpponentHandBacks);
}

function extraRemaining(zone: CardTableZone): number {
  return Math.max(0, zone.count - zone.cards.length - extraBacks(zone));
}

function isEmpty(): boolean {
  return props.zones.every((zone) => zone.count === 0 && zone.cards.length === 0);
}
</script>

<template>
  <div class="hand" data-card-table-hand @dragend="dragActive = false">
    <p v-if="isEmpty()" class="hand__empty">{{ cardTablePresentationService.getHandEmptyLabel() }}</p>
    <section v-for="zone in props.zones" :key="zone.id" class="hand__zone">
      <div
        :ref="(element) => setCardsRef(zone.id, element)"
        class="hand__cards"
        :class="{
          'hand__cards--drop': isDragOver(zone.id),
          'hand__cards--empty': zone.cards.length === 0 && extraBacks(zone) === 0,
        }"
        @dragover="onDragOver($event, zone)"
        @dragleave="onDragLeave($event, zone)"
        @drop="onDrop($event, zone)"
      >
        <CardTableCardTile
          v-for="card in cardTableBoardService.getZoneCards(zone)"
          :key="card.id"
          :detail="props.detail"
          :zone="zone"
          :card="card"
          :current-user-id="props.currentUserId"
          size="hand"
          :readonly="props.readonly"
          @preview="emit('preview', $event, zone)"
          @action="(id, target, targetZone) => emit('action', id, target, targetZone)"
          @hover="onCardHover"
          @leave="onCardLeave"
          @drag-start="onCardDragStart"
        />
        <CardTableCardBack v-for="index in extraBacks(zone)" :key="`back-${index}`" size="hand" />
        <span v-if="extraRemaining(zone) > 0" class="hand__extra">+{{ extraRemaining(zone) }}</span>
      </div>
    </section>
  </div>
</template>

<style scoped>
.hand {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
  min-height: 0;
}

.hand__empty {
  margin: 0;
  padding: 8px;
  color: rgba(231, 236, 232, 0.5);
  font-size: 12px;
}

.hand__zone {
  display: flex;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
}

.hand__cards {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: flex-start;
  justify-content: safe center;
  min-width: 0;
  min-height: 0;
  max-height: 34vh;
  padding: 2px 0;
  overflow-x: hidden;
  overflow-y: auto;
  border: 1px solid transparent;
  border-radius: 10px;
}

.hand__cards :deep(.card-tile) {
  width: min(var(--tile-width), 100%);
  min-width: 0;
}

/* Пустая рука остаётся заметной целью для перетаскивания, а не полоской. */
.hand__cards--empty {
  min-height: 96px;
}

.hand__cards--drop {
  border-color: rgba(143, 211, 182, 0.45);
  background: rgba(143, 211, 182, 0.06);
}

.hand__extra {
  align-self: center;
  padding: 0 8px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.14);
  font-size: 12px;
  font-weight: 700;
}
</style>
