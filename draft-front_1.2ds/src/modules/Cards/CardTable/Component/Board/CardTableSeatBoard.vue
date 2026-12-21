<script setup lang="ts">
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSeatLayout } from '@/modules/Cards/CardTable/Dto/Board/CardTableSeatLayout';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import type { CardTableZoneActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneActionId';
import CardTableSeatHeader from '@/modules/Cards/CardTable/Component/Board/CardTableSeatHeader.vue';
import CardTableSeatInfo from '@/modules/Cards/CardTable/Component/Board/CardTableSeatInfo.vue';
import CardTableBattlefield from '@/modules/Cards/CardTable/Component/Board/CardTableBattlefield.vue';
import CardTableHand from '@/modules/Cards/CardTable/Component/Board/CardTableHand.vue';
import CardTablePileShelf from '@/modules/Cards/CardTable/Component/Board/CardTablePileShelf.vue';
import CardTableStackZone from '@/modules/Cards/CardTable/Component/Board/CardTableStackZone.vue';

const props = withDefaults(
  defineProps<{
    detail: CardTableDetail;
    layout: CardTableSeatLayout;
    currentUserId: number | null;
    variant: 'active' | 'opponent';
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
  <section class="seat" :class="`seat--${props.variant}`">
    <template v-if="props.variant === 'active'">
      <div class="seat__field">
        <CardTableBattlefield
          :detail="props.detail"
          :zones="props.layout.battlefieldZones"
          :current-user-id="props.currentUserId"
          variant="active"
          :readonly="props.readonly"
          @preview="(card, zone) => emit('preview', card, zone)"
          @action="(id, card, zone) => emit('action', id, card, zone)"
          @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
          @drop-under="(cardId, targetCardId, zoneId) => emit('dropUnder', cardId, targetCardId, zoneId)"
        />
      </div>
      <div class="seat__bottom" data-card-table-player-zone>
        <div class="seat__corner">
          <CardTablePileShelf
            class="seat__shelf"
            :detail="props.detail"
            :zones="props.layout.pileZones"
            :current-user-id="props.currentUserId"
            variant="active"
            orientation="landscape"
            :readonly="props.readonly"
            @preview="(card, zone) => emit('preview', card, zone)"
            @zone-action="(id, target) => emit('zoneAction', id, target)"
            @draw-many="(count, target) => emit('drawMany', count, target)"
            @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
          />
          <CardTableSeatInfo
            class="seat__info"
            :detail="props.detail"
            :layout="props.layout"
            :current-user-id="props.currentUserId"
            @updated="emit('updated', $event)"
          />
        </div>
        <CardTableHand
          class="seat__hand"
          :detail="props.detail"
          :zones="props.layout.handZones"
          :current-user-id="props.currentUserId"
          :readonly="props.readonly"
          @preview="(card, zone) => emit('preview', card, zone)"
          @action="(id, card, zone) => emit('action', id, card, zone)"
          @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
        />
        <div class="seat__stacks">
          <CardTableStackZone
            v-for="zone in props.layout.stackZones"
            :key="zone.id"
            :detail="props.detail"
            :zone="zone"
            :current-user-id="props.currentUserId"
            :readonly="props.readonly"
            @preview="(card, zone) => emit('preview', card, zone)"
            @action="(id, card, zone) => emit('action', id, card, zone)"
            @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
            @pop="(stackId, targetId) => emit('pop', stackId, targetId)"
            @stack-to-graveyard="(stackId, targetId) => emit('stackToGraveyard', stackId, targetId)"
            @view="(zone) => emit('zoneAction', 'view', zone)"
          />
        </div>
      </div>
    </template>

    <template v-else>
      <CardTableSeatHeader
        :detail="props.detail"
        :layout="props.layout"
        :current-user-id="props.currentUserId"
        :variant="props.variant"
        @updated="emit('updated', $event)"
      />
      <div class="seat__opponent-body">
        <div class="seat__piles seat__piles--opponent">
          <CardTablePileShelf
            :detail="props.detail"
            :zones="props.layout.pileZones"
            :current-user-id="props.currentUserId"
            variant="opponent"
            orientation="landscape"
            :readonly="props.readonly"
            @preview="(card, zone) => emit('preview', card, zone)"
            @zone-action="(id, target) => emit('zoneAction', id, target)"
            @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
          />
          <CardTableStackZone
            v-for="zone in props.layout.stackZones"
            :key="zone.id"
            :detail="props.detail"
            :zone="zone"
            :current-user-id="props.currentUserId"
            :readonly="props.readonly"
            @preview="(card, zone) => emit('preview', card, zone)"
            @action="(id, card, zone) => emit('action', id, card, zone)"
            @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
            @view="(zone) => emit('zoneAction', 'view', zone)"
          />
        </div>
        <CardTableBattlefield
          :detail="props.detail"
          :zones="props.layout.battlefieldZones"
          :current-user-id="props.currentUserId"
          variant="opponent"
          :readonly="props.readonly"
          @preview="(card, zone) => emit('preview', card, zone)"
          @action="(id, card, zone) => emit('action', id, card, zone)"
          @drop="(cardId, zoneId, dropIndex) => emit('drop', cardId, zoneId, dropIndex)"
          @drop-under="(cardId, targetCardId, zoneId) => emit('dropUnder', cardId, targetCardId, zoneId)"
        />
      </div>
    </template>
  </section>
</template>

<style scoped>
.seat {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
  min-height: 0;
}

.seat--active {
  flex: 1 1 auto;
  padding: 4px;
  overflow: clip;
  border: 1px dashed rgba(231, 236, 232, 0.22);
  border-radius: 12px;
}

.seat--opponent {
  gap: 4px;
  max-height: 100%;
  padding: 4px;
  overflow: clip;
  border: 1px dashed rgba(231, 236, 232, 0.18);
  border-radius: 12px;
}

.seat__field {
  flex: 1 1 auto;
  min-height: 0;
  overflow-x: hidden;
  overflow-y: auto;
}

.seat__bottom {
  display: flex;
  flex: 0 0 auto;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 6px;
  min-width: 0;
  min-height: 0;
  padding-block: 4px 2px;
  border-top: 1px dashed rgba(143, 211, 182, 0.28);
}

.seat__corner {
  display: flex;
  flex: 0 0 auto;
  align-items: flex-end;
  gap: 6px;
  min-width: 0;
}

.seat__shelf {
  flex: 0 0 auto;
}

.seat__info {
  flex: 0 1 auto;
}

.seat__hand {
  flex: 1 1 240px;
  min-width: 0;
}

.seat__stacks {
  display: flex;
  flex: 0 0 auto;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 6px;
  min-width: 0;
}

.seat__piles {
  display: flex;
  flex: 1 1 auto;
  flex-wrap: wrap;
  gap: 4px;
  align-items: flex-end;
  min-width: 0;
  overflow: visible;
}

.seat__piles--opponent {
  max-width: none;
}

.seat__opponent-body {
  display: flex;
  flex: 1 1 auto;
  flex-wrap: wrap;
  gap: 8px;
  align-items: flex-start;
  min-width: 0;
  min-height: 0;
  overflow-x: hidden;
  overflow-y: auto;
}

.seat__opponent-body > .battlefield {
  flex: 1 1 220px;
  min-width: 0;
}

@media (max-width: 720px) {
  .seat__bottom {
    align-items: stretch;
  }

  .seat__corner {
    flex-wrap: wrap;
  }

  .seat__piles {
    max-width: none;
  }
}
</style>
