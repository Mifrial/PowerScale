<script setup lang="ts">
import { computed, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableCardActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableCardActionId';
import type { CardTableZoneActionId } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneActionId';
import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';
import { cardTableBoardService } from '@/modules/Cards/CardTable/Service/Instance/cardTableBoardService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import CardTableCardTile from '@/modules/Cards/CardTable/Component/Board/CardTableCardTile.vue';
import CardTableCardBack from '@/modules/Cards/CardTable/Component/Board/CardTableCardBack.vue';

const props = defineProps<{
  modelValue: boolean;
  detail: CardTableDetail;
  zoneId: number | null;
  currentUserId: number | null;
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  preview: [card: CardInstanceView, zone: CardTableZone];
  action: [id: CardTableCardActionId, card: CardInstanceView, zone: CardTableZone];
  zoneAction: [id: CardTableZoneActionId, zone: CardTableZone];
}>();

const zone = computed(() => props.detail.zones.find((entry) => entry.id === props.zoneId) ?? null);
const title = computed(() => (zone.value ? cardTablePresentationService.getZoneTitle(zone.value) : ''));
const isReadOnly = computed(() => props.detail.table.status !== 'running');
const isClosed = computed(() => zone.value !== null && (zone.value.kind === 'deck' || zone.value.hidden));
const cards = computed(() => (zone.value ? cardTableBoardService.getZoneCards(zone.value) : []));
const backCount = computed(() => {
  if (!zone.value) return 0;
  if (isClosed.value) return Math.min(zone.value.count, CARD_TABLE_BOARD.maxViewerBacks);

  return Math.min(Math.max(0, zone.value.count - cards.value.length), CARD_TABLE_BOARD.maxViewerBacks);
});
const extraCount = computed(() => {
  if (!zone.value) return 0;
  const shown = isClosed.value ? backCount.value : cards.value.length + backCount.value;

  return Math.max(0, zone.value.count - shown);
});
const actions = computed(() =>
  zone.value
    ? cardTableBoardService
        .getZoneActions(props.detail, zone.value, props.currentUserId)
        .filter((action) => action.id !== 'view')
    : [],
);

watch(zone, (value) => {
  if (value === null && props.modelValue) emit('update:modelValue', false);
});
</script>

<template>
  <!-- Без зоны диалог не открывается: иначе остаётся пустой оверлей на весь экран. -->
  <v-dialog
    :model-value="props.modelValue && zone !== null"
    max-width="760"
    scrollable
    @update:model-value="emit('update:modelValue', $event)"
  >
    <v-card v-if="zone" class="zone-viewer">
      <v-card-title class="zone-viewer__title">
        <span class="zone-viewer__name">{{ title }}</span>
        <span class="zone-viewer__count">{{ zone.count }}</span>
      </v-card-title>
      <v-card-text class="zone-viewer__body">
        <p v-if="zone.kind === 'deck'" class="zone-viewer__note">
          {{ cardTablePresentationService.getDeckViewerNote() }}
        </p>
        <div class="zone-viewer__grid">
          <CardTableCardTile
            v-for="card in isClosed ? [] : cards"
            :key="card.id"
            :detail="props.detail"
            :zone="zone"
            :card="card"
            :current-user-id="props.currentUserId"
            size="compact"
            :readonly="isReadOnly"
            @preview="(card, target) => emit('preview', card, target)"
            @action="(id, card, target) => emit('action', id, card, target)"
          />
          <CardTableCardBack v-for="index in backCount" :key="`back-${index}`" size="compact" />
          <span v-if="extraCount > 0" class="zone-viewer__extra">+{{ extraCount }}</span>
        </div>
        <p v-if="zone.count === 0" class="zone-viewer__note">
          {{ cardTablePresentationService.getZoneEmptyLabel(zone) }}
        </p>
      </v-card-text>
      <v-card-actions class="zone-viewer__actions">
        <v-btn
          v-for="action in actions"
          :key="action.id"
          size="small"
          variant="tonal"
          @click="emit('zoneAction', action.id, zone)"
        >
          {{ action.label }}
        </v-btn>
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Закрыть</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.zone-viewer {
  --v-theme-primary: 143, 211, 182;
  --v-theme-surface: 29, 37, 34;
  --v-theme-on-surface: 231, 236, 232;
  background: linear-gradient(180deg, #27302c, #1d2522);
  color: #e7ece8;
}

.zone-viewer__title {
  display: flex;
  align-items: center;
  gap: 8px;
}

.zone-viewer__name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.zone-viewer__count {
  padding: 0 8px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.14);
  font-size: 12px;
}

.zone-viewer__body {
  max-height: 60vh;
}

.zone-viewer__note {
  margin: 0 0 8px;
  color: rgba(231, 236, 232, 0.6);
  font-size: 12px;
}

.zone-viewer__grid {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: flex-start;
}

.zone-viewer__extra {
  align-self: center;
  padding: 0 8px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.14);
  font-size: 12px;
  font-weight: 700;
}

.zone-viewer__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}
</style>
