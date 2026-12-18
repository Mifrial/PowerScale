<script setup lang="ts">
import { ref } from 'vue';
import type { ComponentPublicInstance } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { findDropIndex } from '@/modules/Cards/CardTable/Utils/Dom/findDropIndex';
import { isArrowDrag } from '@/modules/Cards/CardTable/Utils/Dom/isArrowDrag';
import CardTableCardTile from '@/modules/Cards/CardTable/Component/Board/CardTableCardTile.vue';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    zones: CardTableZone[];
    currentUserId: number | null;
    variant?: 'active' | 'opponent' | 'table';
    readonly?: boolean;
  }>(),
  {
    variant: 'active',
    readonly: false,
  },
);

const emit = defineEmits<{
  preview: [card: CardInstanceView, zone: CardTableZone];
  action: [id: CardTableCardActionId, card: CardInstanceView, zone: CardTableZone];
  drop: [cardId: number, zoneId: number, dropIndex: number];
}>();

const containers = new Map<number, HTMLElement>();
const dragOverZoneIds = ref<number[]>([]);

function setCardsRef(zoneId: number, element: Element | ComponentPublicInstance | null): void {
  if (element instanceof HTMLElement) containers.set(zoneId, element);
  else containers.delete(zoneId);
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

function zoneTitle(zone: CardTableZone): string {
  return cardTablePresentationService.getZoneTitle(zone);
}

function emptyLabel(zone: CardTableZone): string {
  return cardTablePresentationService.getBattlefieldEmptyLabel(zone);
}

function canDrop(zone: CardTableZone): boolean {
  return !props.readonly && cardTableBoardService.canDropOnZone(props.detail, zone, props.currentUserId);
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

function cardsOf(zone: CardTableZone): CardInstanceView[] {
  return cardTableBoardService.getZoneCards(zone);
}
</script>

<template>
  <div class="battlefield" :class="`battlefield--${props.variant}`">
    <section
      v-for="zone in props.zones"
      :key="zone.id"
      class="battlefield__zone"
      :class="{ 'battlefield__zone--drop': isDragOver(zone.id) }"
      @dragover="onDragOver($event, zone)"
      @dragleave="onDragLeave($event, zone)"
      @drop="onDrop($event, zone)"
    >
      <header v-if="props.variant === 'table'" class="battlefield__header">
        <span class="battlefield__title">{{ zoneTitle(zone) }}</span>
        <span class="battlefield__count">{{ zone.count }}</span>
      </header>
      <div :ref="(element) => setCardsRef(zone.id, element)" class="battlefield__cards">
        <CardTableCardTile
          v-for="card in cardsOf(zone)"
          :key="card.id"
          :detail="props.detail"
          :zone="zone"
          :card="card"
          :current-user-id="props.currentUserId"
          size="compact"
          :readonly="props.readonly"
          @preview="emit('preview', $event, zone)"
          @action="(id, target, targetZone) => emit('action', id, target, targetZone)"
        />
        <p v-if="zone.cards.length === 0 && props.variant !== 'opponent'" class="battlefield__empty">
          {{ emptyLabel(zone) }}
        </p>
      </div>
    </section>
  </div>
</template>

<style scoped>
.battlefield {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-height: 0;
}

.battlefield__zone {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-height: 0;
  padding: 2px 0;
  border: 1px solid transparent;
  border-radius: 10px;
}

.battlefield__zone--drop {
  border-color: rgba(143, 211, 182, 0.5);
  background: rgba(143, 211, 182, 0.07);
}

.battlefield__header {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
}

.battlefield__title {
  overflow: hidden;
  flex: 1;
  color: rgba(231, 236, 232, 0.82);
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.02em;
  text-overflow: ellipsis;
  text-transform: uppercase;
  white-space: nowrap;
}

.battlefield__count {
  flex: 0 0 auto;
  padding: 0 6px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.12);
  font-size: 11px;
  font-weight: 700;
}

.battlefield__cards {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: flex-start;
  min-height: 72px;
  overscroll-behavior: contain;
}

.battlefield__empty {
  margin: 0;
  padding: 12px 8px;
  color: rgba(231, 236, 232, 0.5);
  font-size: 12px;
}

.battlefield--opponent .battlefield__cards {
  flex-wrap: nowrap;
  min-height: 40px;
  max-height: 220px;
  overflow-x: auto;
  overflow-y: hidden;
}

.battlefield--opponent .battlefield__zone {
  padding: 4px;
}
</style>
