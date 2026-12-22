<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type { ComponentPublicInstance, CSSProperties } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import type { CardTableZoneEntry } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneEntry';
import type { CardTableZoneBlock } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneBlock';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import { cardTableGroupService } from '@/modules/Cards/CardTable/Service/Instance/cardTableGroupService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { findDropIndex } from '@/modules/Cards/CardTable/Utils/Dom/findDropIndex';
import { isArrowDrag } from '@/modules/Cards/CardTable/Utils/Dom/isArrowDrag';
import CardTableCardTile from '@/modules/Cards/CardTable/Component/Board/CardTableCardTile.vue';
import CardTableGroupTile from '@/modules/Cards/CardTable/Component/Board/CardTableGroupTile.vue';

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
  dropUnder: [cardId: number, targetCardId: number, zoneId: number];
}>();

const containers = new Map<number, HTMLElement>();
const containerWidths = ref<Record<number, number>>({});
const dragOverZoneIds = ref<number[]>([]);
const expandedGroupIds = ref<number[]>([]);
const collapsedGroupIds = ref<number[]>([]);
const defaultExpandedGroupIds = computed(() => {
  const result = new Set<number>();
  for (const zone of props.zones) {
    for (const entry of cardTableGroupService.getZoneEntries(props.detail.links, zone)) {
      if (entry.kind === 'card' || entry.members.length === 0) continue;
      if (cardTableBoardService.isGroupExpandedByDefault(props.detail, entry.card)) result.add(entry.card.id);
    }
  }

  return result;
});
const expandedGroups = computed(() => {
  const result = new Set(defaultExpandedGroupIds.value);
  for (const id of collapsedGroupIds.value) result.delete(id);
  for (const id of expandedGroupIds.value) result.add(id);

  return result;
});
const dropHint = ref<{ zoneId: number; cardId: number | null; index: number | null } | null>(null);
const entriesByZone = computed(() => {
  const result = new Map<number, CardTableZoneEntry[]>();
  for (const zone of props.zones) {
    result.set(zone.id, cardTableGroupService.getVisibleEntries(props.detail.links, zone, expandedGroups.value));
  }

  return result;
});
const blocksByZone = computed(() => {
  const result = new Map<number, CardTableZoneBlock[]>();
  for (const zone of props.zones) {
    result.set(zone.id, cardTableGroupService.getZoneBlocks(entriesOf(zone)));
  }

  return result;
});

function setCardsRef(zoneId: number, element: Element | ComponentPublicInstance | null): void {
  if (element instanceof HTMLElement) {
    containers.set(zoneId, element);
    measureZone(zoneId, element);

    return;
  }
  containers.delete(zoneId);
  const next = { ...containerWidths.value };
  delete next[zoneId];
  containerWidths.value = next;
}

function measureZone(zoneId: number, element: HTMLElement): void {
  const width = element.clientWidth;
  if (containerWidths.value[zoneId] === width) return;
  containerWidths.value = { ...containerWidths.value, [zoneId]: width };
}

function measureZones(): void {
  for (const [zoneId, element] of containers) measureZone(zoneId, element);
}

onMounted(() => {
  window.addEventListener('resize', measureZones);
  measureZones();
});

onBeforeUnmount(() => window.removeEventListener('resize', measureZones));

/**
 * Сколько колонок займёт развёрнутая группа: по числу карт, но не больше,
 * чем помещается в зону.
 */
function getGroupStyle(zone: CardTableZone, count: number): CSSProperties {
  const cardMin = props.variant === 'opponent' ? 96 : 112;
  const width = containerWidths.value[zone.id] ?? 0;
  const columns = width > 0 ? Math.max(1, Math.floor((width + 8) / (cardMin + 8))) : 1;
  const span = Math.min(count, columns);

  return { gridColumn: `span ${span}`, '--group-columns': String(span) } as CSSProperties;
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
  setDropHint(resolveDropHint(event, zone));
}

function onDragLeave(event: DragEvent, zone: CardTableZone): void {
  const element = event.currentTarget;
  const related = event.relatedTarget;
  if (element instanceof Node && related instanceof Node && element.contains(related)) return;
  setDragOver(zone.id, false);
  if (dropHint.value?.zoneId === zone.id) setDropHint(null);
}

function onDrop(event: DragEvent, zone: CardTableZone): void {
  setDragOver(zone.id, false);
  const hint = dropHint.value?.zoneId === zone.id ? dropHint.value : null;
  setDropHint(null);
  if (isArrowDrag(event)) return;
  if (!canDrop(zone)) return;
  event.preventDefault();
  const raw = event.dataTransfer?.getData(CARD_TABLE_BOARD.cardDataMime) ?? '';
  const cardId = Number(raw);
  if (!Number.isInteger(cardId) || cardId <= 0) return;
  if (hint !== null && hint.cardId !== null) {
    emit('dropUnder', cardId, hint.cardId, zone.id);

    return;
  }
  const dropIndex = hint?.index ?? findDropIndex(event, containers.get(zone.id) ?? null, '.card-tile');
  const resolvedIndex = cardTableGroupService.resolveVisibleDropIndex(zone, entriesOf(zone), dropIndex);
  emit('drop', cardId, zone.id, resolvedIndex);
}

function resolveDropHint(
  event: DragEvent,
  zone: CardTableZone,
): { zoneId: number; cardId: number | null; index: number | null } {
  const container = containers.get(zone.id) ?? null;
  const element = event.target instanceof Element ? event.target.closest<HTMLElement>('[data-card-id]') : null;
  if (container !== null && element !== null && container.contains(element)) {
    const cardId = Number(element.dataset.cardId);
    const rect = element.getBoundingClientRect();
    if (Number.isInteger(cardId) && cardId > 0 && rect.width > 0 && rect.height > 0) {
      const relativeX = (event.clientX - rect.left) / rect.width;
      const relativeY = (event.clientY - rect.top) / rect.height;
      if (relativeX > 0.3 && relativeX < 0.7 && relativeY > 0.3 && relativeY < 0.7) {
        return { zoneId: zone.id, cardId, index: null };
      }
    }
  }

  return { zoneId: zone.id, cardId: null, index: findDropIndex(event, container, '.card-tile') };
}

function setDropHint(next: { zoneId: number; cardId: number | null; index: number | null } | null): void {
  const current = dropHint.value;
  if (current === null && next === null) return;
  if (
    current !== null &&
    next !== null &&
    current.zoneId === next.zoneId &&
    current.cardId === next.cardId &&
    current.index === next.index
  ) {
    return;
  }
  dropHint.value = next;
}

function slotClass(entry: CardTableZoneEntry, index: number, zone: CardTableZone): Record<string, boolean> {
  const hint = dropHint.value;
  if (hint === null || hint.zoneId !== zone.id) return {};
  const entries = entriesOf(zone);

  return {
    'battlefield__slot--under': hint.cardId === entry.card.id,
    'battlefield__slot--before': hint.index !== null && hint.index === index,
    'battlefield__slot--after': hint.index !== null && hint.index >= entries.length && index === entries.length - 1,
  };
}

function entriesOf(zone: CardTableZone): CardTableZoneEntry[] {
  return entriesByZone.value.get(zone.id) ?? [];
}

function blocksOf(zone: CardTableZone): CardTableZoneBlock[] {
  return blocksByZone.value.get(zone.id) ?? [];
}

function isGroupExpanded(entry: CardTableZoneEntry): boolean {
  return expandedGroups.value.has(entry.card.id);
}

function toggleGroup(entry: CardTableZoneEntry): void {
  const id = entry.card.id;
  if (isGroupExpanded(entry)) {
    expandedGroupIds.value = expandedGroupIds.value.filter((value) => value !== id);
    if (!collapsedGroupIds.value.includes(id)) collapsedGroupIds.value = [...collapsedGroupIds.value, id];

    return;
  }
  collapsedGroupIds.value = collapsedGroupIds.value.filter((value) => value !== id);
  if (!expandedGroupIds.value.includes(id)) expandedGroupIds.value = [...expandedGroupIds.value, id];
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
        <template v-for="block in blocksOf(zone)" :key="block.anchor.card.id">
          <div
            v-if="block.members.length > 0"
            class="battlefield__group"
            :style="getGroupStyle(zone, block.anchor.members.length + 1)"
          >
            <div class="battlefield__group-grid">
              <CardTableGroupTile
                :class="slotClass(block.anchor, block.startIndex, zone)"
                :detail="props.detail"
                :zone="zone"
                :entry="block.anchor"
                expanded
                :current-user-id="props.currentUserId"
                :readonly="props.readonly"
                @preview="(card, target) => emit('preview', card, target)"
                @action="(id, card, target) => emit('action', id, card, target)"
                @toggle="toggleGroup(block.anchor)"
              />
              <div
                v-for="(entry, memberIndex) in block.members"
                :key="entry.card.id"
                class="battlefield__member"
                :class="slotClass(entry, block.startIndex + 1 + memberIndex, zone)"
              >
                <span class="battlefield__member-mark" aria-hidden="true">
                  <i :class="entry.kind === 'tokens' ? 'mdi mdi-layers-outline' : 'mdi mdi-link-variant'" />
                </span>
                <CardTableCardTile
                  :detail="props.detail"
                  :zone="zone"
                  :card="entry.card"
                  :current-user-id="props.currentUserId"
                  size="compact"
                  :readonly="props.readonly"
                  @preview="(card, target) => emit('preview', card, target)"
                  @action="(id, card, target) => emit('action', id, card, target)"
                />
              </div>
            </div>
          </div>
          <CardTableGroupTile
            v-else-if="block.anchor.kind !== 'card'"
            :class="slotClass(block.anchor, block.startIndex, zone)"
            :detail="props.detail"
            :zone="zone"
            :entry="block.anchor"
            :expanded="false"
            :current-user-id="props.currentUserId"
            :readonly="props.readonly"
            @preview="(card, target) => emit('preview', card, target)"
            @action="(id, card, target) => emit('action', id, card, target)"
            @toggle="toggleGroup(block.anchor)"
          />
          <CardTableCardTile
            v-else
            :class="slotClass(block.anchor, block.startIndex, zone)"
            :detail="props.detail"
            :zone="zone"
            :card="block.anchor.card"
            :current-user-id="props.currentUserId"
            size="compact"
            :readonly="props.readonly"
            @preview="(card, target) => emit('preview', card, target)"
            @action="(id, card, target) => emit('action', id, card, target)"
          />
        </template>
        <p v-if="zone.cards.length === 0 && props.variant !== 'opponent'" class="battlefield__empty">
          {{ emptyLabel(zone) }}
        </p>
      </div>
    </section>
  </div>
</template>

<style scoped>
.battlefield {
  --battlefield-card-min: 112px;

  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
  min-height: 0;
}

.battlefield__zone {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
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
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(var(--battlefield-card-min), 100%), 1fr));
  gap: 8px;
  align-items: start;
  align-content: start;
  min-width: 0;
  min-height: 0;
}

.battlefield__group {
  min-width: 0;
  padding: 6px;
  border: 1px dashed rgba(143, 211, 182, 0.35);
  border-radius: 12px;
  background: rgba(143, 211, 182, 0.06);
}

.battlefield__group-grid {
  display: grid;
  grid-template-columns: repeat(var(--group-columns, 1), minmax(0, 1fr));
  gap: 8px;
  align-items: start;
  min-width: 0;
}

.battlefield__cards :deep(.card-tile) {
  width: 100%;
  min-width: 0;
}

.battlefield__cards :deep(.battlefield__slot--under) {
  border-radius: 10px;
  box-shadow: 0 0 0 2px rgba(143, 211, 182, 0.9);
}

.battlefield__cards :deep(.battlefield__slot--under)::after {
  content: 'Под карту';
  position: absolute;
  right: 4px;
  bottom: 4px;
  z-index: 7;
  padding: 1px 5px;
  border-radius: 999px;
  background: rgba(16, 22, 20, 0.92);
  color: #8fd3b6;
  font-size: 10px;
  font-weight: 700;
  pointer-events: none;
}

.battlefield__cards :deep(.battlefield__slot--before)::before,
.battlefield__cards :deep(.battlefield__slot--after)::after {
  content: '';
  position: absolute;
  top: 0;
  bottom: 0;
  z-index: 6;
  width: 3px;
  border-radius: 2px;
  background: #8fd3b6;
  box-shadow: 0 0 6px rgba(143, 211, 182, 0.8);
  pointer-events: none;
}

.battlefield__cards :deep(.battlefield__slot--before)::before {
  left: -6px;
}

.battlefield__cards :deep(.battlefield__slot--after)::after {
  right: -6px;
}

.battlefield__member {
  position: relative;
  min-width: 0;
}

.battlefield__member-mark {
  position: absolute;
  top: 2px;
  left: 2px;
  z-index: 2;
  padding: 1px 3px;
  border-radius: 6px;
  background: rgba(16, 22, 20, 0.85);
  color: rgba(143, 211, 182, 0.95);
  font-size: 12px;
  pointer-events: none;
}

.battlefield__empty {
  grid-column: 1 / -1;
  margin: 0;
  padding: 12px 8px;
  color: rgba(231, 236, 232, 0.5);
  font-size: 12px;
}

.battlefield--opponent {
  --battlefield-card-min: 96px;
}

/* Пустая зона остаётся удобной целью для перетаскивания, а не полоской в пару пикселей. */
.battlefield--active .battlefield__cards {
  min-height: 128px;
}

.battlefield--opponent .battlefield__zone {
  padding: 0;
}
</style>
