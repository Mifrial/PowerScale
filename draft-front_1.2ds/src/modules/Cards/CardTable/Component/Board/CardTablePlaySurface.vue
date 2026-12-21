<script setup lang="ts">
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableBoardLayout } from '@/modules/Cards/CardTable/Dto/Board/CardTableBoardLayout';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import type { CardTableZoneActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneActionId';
import CardTableSeatBoard from '@/modules/Cards/CardTable/Component/Board/CardTableSeatBoard.vue';
import CardTableBattlefield from '@/modules/Cards/CardTable/Component/Board/CardTableBattlefield.vue';
import CardTableZonePile from '@/modules/Cards/CardTable/Component/Board/CardTableZonePile.vue';
import CardTablePileShelf from '@/modules/Cards/CardTable/Component/Board/CardTablePileShelf.vue';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    layout: CardTableBoardLayout;
    currentUserId: number | null;
    readonly?: boolean;
  }>(),
  { readonly: false },
);

const emit = defineEmits<{
  preview: [card: CardInstanceView, zone: CardTableZone];
  action: [id: CardTableCardActionId, card: CardInstanceView, zone: CardTableZone];
  drop: [cardId: number, zoneId: number, dropIndex: number];
  dropUnder: [cardId: number, targetCardId: number, zoneId: number];
  drawMany: [count: number, zone: CardTableZone];
  zoneAction: [id: CardTableZoneActionId, zone: CardTableZone];
  pop: [stackZoneId: number, targetZoneId: number];
  stackToGraveyard: [stackZoneId: number, graveyardZoneId: number];
  updated: [detail: CardTableDetail];
}>();
</script>

<template>
  <div class="play-surface">
    <section v-if="props.layout.opponents.length > 0" class="play-surface__opponents" aria-label="Оппоненты">
      <CardTableSeatBoard
        v-for="seatLayout in props.layout.opponents"
        :key="seatLayout.seat.id"
        :detail="props.detail"
        :layout="seatLayout"
        :current-user-id="props.currentUserId"
        variant="opponent"
        :readonly="props.readonly"
        @preview="(card, zone) => emit('preview', card, zone)"
        @action="(id, card, zone) => emit('action', id, card, zone)"
        @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
        @drop-under="(cardId, targetCardId, zoneId) => emit('dropUnder', cardId, targetCardId, zoneId)"
        @zone-action="(id, zone) => emit('zoneAction', id, zone)"
        @updated="emit('updated', $event)"
      />
    </section>

    <section
      v-if="
        props.layout.table.battlefieldZones.length > 0 ||
        props.layout.table.pileZones.length > 0 ||
        props.layout.table.otherZones.length > 0
      "
      class="play-surface__center"
      aria-label="Общие зоны"
    >
      <CardTableBattlefield
        :detail="props.detail"
        :zones="props.layout.table.battlefieldZones"
        :current-user-id="props.currentUserId"
        variant="table"
        :readonly="props.readonly"
        @preview="(card, zone) => emit('preview', card, zone)"
        @action="(id, card, zone) => emit('action', id, card, zone)"
        @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
        @drop-under="(cardId, targetCardId, zoneId) => emit('dropUnder', cardId, targetCardId, zoneId)"
      />
      <div v-if="props.layout.table.pileZones.length > 0" class="play-surface__piles">
        <CardTablePileShelf
          :detail="props.detail"
          :zones="props.layout.table.pileZones"
          :current-user-id="props.currentUserId"
          variant="table"
          :readonly="props.readonly"
          @preview="(card, target) => emit('preview', card, target)"
          @zone-action="(id, target) => emit('zoneAction', id, target)"
          @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
        />
      </div>
      <div v-if="props.layout.table.otherZones.length > 0" class="play-surface__piles">
        <CardTableZonePile
          v-for="zone in props.layout.table.otherZones"
          :key="zone.id"
          :detail="props.detail"
          :zone="zone"
          :current-user-id="props.currentUserId"
          variant="table"
          :readonly="props.readonly"
          @preview="(card, target) => emit('preview', card, target)"
          @zone-action="(id, target) => emit('zoneAction', id, target)"
          @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
        />
      </div>
    </section>

    <section v-if="props.layout.activeSeat" class="play-surface__active" aria-label="Ваш стул">
      <CardTableSeatBoard
        :detail="props.detail"
        :layout="props.layout.activeSeat"
        :current-user-id="props.currentUserId"
        variant="active"
        :readonly="props.readonly"
        @preview="(card, zone) => emit('preview', card, zone)"
        @action="(id, card, zone) => emit('action', id, card, zone)"
        @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
        @drop-under="(cardId, targetCardId, zoneId) => emit('dropUnder', cardId, targetCardId, zoneId)"
        @draw-many="(count, zone) => emit('drawMany', count, zone)"
        @zone-action="(id, zone) => emit('zoneAction', id, zone)"
        @pop="(stackId, targetId) => emit('pop', stackId, targetId)"
        @stack-to-graveyard="(stackId, targetId) => emit('stackToGraveyard', stackId, targetId)"
        @updated="emit('updated', $event)"
      />
    </section>
    <p v-else class="play-surface__observer">
      Наблюдатель: показаны общие зоны и стулья. Действия доступны по правам стола.
    </p>
  </div>
</template>

<style scoped>
.play-surface {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
  min-height: 0;
  overflow: clip;
}

.play-surface__opponents {
  display: flex;
  flex: 0 1 auto;
  flex-wrap: wrap;
  gap: 6px;
  max-height: 38%;
  padding-bottom: 2px;
  overflow-x: hidden;
  overflow-y: auto;
}

.play-surface__opponents > * {
  flex: 1 1 300px;
  min-width: 260px;
  max-width: 100%;
}

.play-surface__center {
  display: flex;
  flex: 0 1 auto;
  flex-wrap: wrap;
  gap: 8px;
  align-items: flex-start;
  max-height: 30%;
  padding: 4px;
  overflow-x: hidden;
  overflow-y: auto;
  border: 1px dashed rgba(231, 236, 232, 0.16);
  border-radius: 12px;
}

.play-surface__piles {
  display: flex;
  flex: 0 0 auto;
  flex-wrap: wrap;
  gap: 4px;
  align-items: flex-end;
  min-width: 0;
}

.play-surface__center > .battlefield {
  flex: 1 1 260px;
  min-width: 0;
}

.play-surface__active {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  min-height: 0;
}

.play-surface__observer {
  margin: 0;
  padding: 12px;
  color: rgba(231, 236, 232, 0.6);
  font-size: 13px;
}
</style>
