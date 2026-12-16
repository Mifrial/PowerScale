<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import CardTableZoneView from '@/modules/Cards/CardTable/Component/Board/CardTableZone.vue';
import CardTableStackZone from '@/modules/Cards/CardTable/Component/Board/CardTableStackZone.vue';
import CardTableTransferDialog from '@/modules/Cards/CardTable/Component/Board/CardTableTransferDialog.vue';
import CardTableTurnPicker from '@/modules/Cards/CardTable/Component/Board/CardTableTurnPicker.vue';
import CardTableProgressBar from '@/modules/Cards/CardTable/Component/Board/CardTableProgressBar.vue';
import CardTableSeatCountersPanel from '@/modules/Cards/CardTable/Component/Board/CardTableSeatCountersPanel.vue';
import CardTableCounterEditor from '@/modules/Cards/CardTable/Component/Board/CardTableCounterEditor.vue';
import CardTableTokenDialog from '@/modules/Cards/CardTable/Component/Board/CardTableTokenDialog.vue';

const props = defineProps<{
  detail: CardTableDetail;
  currentUserId: number | null;
}>();

const emit = defineEmits<{ updated: [detail: CardTableDetail] }>();
const mutation = useCardTableMutation(
  (detail) => emit('updated', detail),
  undefined,
  () => props.detail.table.version,
);
const dialogOpen = ref(false);
const dialogTitle = ref('');
const dialogTargets = ref<{ seat: CardTableSeat; zone: CardTableZone }[]>([]);
const dialogMode = ref<'transfer' | 'deal'>('transfer');
const activeCardId = ref(0);
const activeDeckZoneId = ref(0);
const turnOpen = ref(false);
const resetOpen = ref(false);
const resetGraveyardId = ref<number | null>(null);
const tokenOpen = ref(false);

const tableZones = computed(() => cardTableViewService.getTableZones(props.detail));
const seatZones = computed(() => cardTableViewService.getSeatZones(props.detail));
const mySeatId = computed(() => cardTableViewService.getMySeatId(props.detail, props.currentUserId));
const isCurrentTurn = computed(() => cardTableViewService.isCurrentTurn(props.detail, props.currentUserId));
const turnTargets = computed(() => cardTableViewService.getTurnTargets(props.detail, props.currentUserId));
const finished = computed(() => props.detail.table.status === 'finished');
const canUntapMine = computed(() => cardTableViewService.canUntapMine(props.detail, props.currentUserId));
const ownHandZone = computed(
  () => cardTableViewService.getOwnZonesByKind(props.detail, props.currentUserId, 'hand')[0] ?? null,
);
const ownGraveyards = computed(() =>
  cardTableViewService.getOwnZonesByKind(props.detail, props.currentUserId, 'graveyard'),
);
const canResetHand = computed(
  () =>
    ownHandZone.value !== null &&
    ownGraveyards.value.some((zone) =>
      ownHandZone.value
        ? cardTableViewService.canResetHand(props.detail, ownHandZone.value, zone, props.currentUserId)
        : false,
    ),
);
const canCreateToken = computed(() => cardTableViewService.canUseSeatedTools(props.detail, props.currentUserId));
const canEditTableCounter = computed(() =>
  cardTableViewService.canEditCounter(props.detail, 'table', props.detail.table.id, props.currentUserId),
);

watch(
  ownGraveyards,
  (zones) => {
    if (!zones.some((zone) => zone.id === resetGraveyardId.value)) {
      resetGraveyardId.value = zones[0]?.id ?? null;
    }
  },
  { immediate: true },
);

function findCard(cardId: number): CardInstanceView | null {
  for (const zone of props.detail.zones) {
    const card = zone.cards.find((entry) => entry.id === cardId);
    if (card) return card;
  }

  return null;
}

function onDrop(cardId: number, targetZoneId: number, dropIndex: number): void {
  const card = findCard(cardId);
  const targetZone = props.detail.zones.find((zone) => zone.id === targetZoneId);
  if (!card || !targetZone) return;
  if (targetZone.kind === 'stack') {
    if (card.zoneId === targetZone.id) return;
    const request = cardTableCommandService.buildPushToStackRequest(props.detail, card.id, targetZone.id);
    void mutation.run(props.detail.table.id, () => getCardTableApi().pushToStack(request));

    return;
  }

  const request = cardTableCommandService.buildMoveRequest(props.detail, card, targetZone, dropIndex);
  void mutation.run(props.detail.table.id, () => getCardTableApi().moveCard(request));
}

function onShuffle(zone: CardTableZone): void {
  const request = cardTableCommandService.buildShuffleRequest(props.detail, zone.id);
  void mutation.run(props.detail.table.id, () => getCardTableApi().shuffleDeck(request));
}

function onDraw(zone: CardTableZone): void {
  const hand = cardTableCommandService.getOwnHandZone(props.detail, mySeatId.value);
  if (!hand) {
    mutation.error.value = 'У стула нет руки';
    mutation.conflict.value = false;

    return;
  }

  const request = cardTableCommandService.buildDrawRequest(props.detail, zone.id, hand.id);
  void mutation.run(props.detail.table.id, () => getCardTableApi().drawTop(request));
}

function onRotate(card: CardInstanceView): void {
  const request = cardTableCommandService.buildRotateRequest(props.detail, card.id, !card.rotated);
  void mutation.run(props.detail.table.id, () => getCardTableApi().rotateCard(request));
}

function onFlip(card: CardInstanceView): void {
  const request = cardTableCommandService.buildFlipRequest(props.detail, card.id, !card.faceUp);
  void mutation.run(props.detail.table.id, () => getCardTableApi().flipCard(request));
}

function openTargetDialog(mode: 'transfer' | 'deal', title: string): void {
  if (mySeatId.value === null) return;
  dialogTargets.value = cardTableCommandService.getTargetHands(props.detail, mySeatId.value);
  if (dialogTargets.value.length === 0) {
    mutation.error.value = 'Нет занятых стулов для передачи';
    mutation.conflict.value = false;

    return;
  }

  dialogTitle.value = title;
  dialogMode.value = mode;
  dialogOpen.value = true;
}

function onTransfer(card: CardInstanceView): void {
  activeCardId.value = card.id;
  openTargetDialog('transfer', 'Передать карту из руки');
}

function onDeal(zone: CardTableZone): void {
  activeDeckZoneId.value = zone.id;
  openTargetDialog('deal', 'Раздать карту из общей колоды');
}

function onTargetSelected(zoneId: number): void {
  if (dialogMode.value === 'transfer') {
    const request = cardTableCommandService.buildTransferRequest(props.detail, activeCardId.value, zoneId);
    void mutation.run(props.detail.table.id, () => getCardTableApi().transferCard(request));
  } else {
    const request = cardTableCommandService.buildDealRequest(props.detail, activeDeckZoneId.value, zoneId);
    void mutation.run(props.detail.table.id, () => getCardTableApi().dealFromSharedDeck(request));
  }
}

function onTurnSelected(seatId: number): void {
  const request = cardTableCommandService.buildTurnRequest(props.detail, seatId);
  void mutation.run(props.detail.table.id, () => getCardTableApi().setTurn(request));
}

function onPushToStack(cardId: number, stackZoneId: number): void {
  const request = cardTableCommandService.buildPushToStackRequest(props.detail, cardId, stackZoneId);
  void mutation.run(props.detail.table.id, () => getCardTableApi().pushToStack(request));
}

function onPopFromStack(stackZoneId: number, targetZoneId: number): void {
  const request = cardTableCommandService.buildPopFromStackRequest(props.detail, stackZoneId, targetZoneId);
  void mutation.run(props.detail.table.id, () => getCardTableApi().popFromStack(request));
}

function onStackToGraveyard(stackZoneId: number, graveyardZoneId: number): void {
  const request = cardTableCommandService.buildStackToGraveyardRequest(props.detail, stackZoneId, graveyardZoneId);
  void mutation.run(props.detail.table.id, () => getCardTableApi().stackToGraveyard(request));
}

function untapMine(): void {
  const request = cardTableCommandService.buildUntapMineRequest(props.detail);
  void mutation.run(props.detail.table.id, () => getCardTableApi().untapMine(request));
}

function confirmResetHand(): void {
  if (!ownHandZone.value || resetGraveyardId.value === null) return;
  const request = cardTableCommandService.buildResetHandRequest(
    props.detail,
    ownHandZone.value.id,
    resetGraveyardId.value,
  );
  resetOpen.value = false;
  void mutation.run(props.detail.table.id, () => getCardTableApi().resetHand(request));
}

function onUpdated(next: CardTableDetail): void {
  emit('updated', next);
}
</script>

<template>
  <div class="pa-3 d-flex flex-column ga-4">
    <v-alert v-if="mutation.error.value" type="error">
      {{ mutation.error.value }}
      <template #append>
        <v-btn
          v-if="mutation.canRetry.value"
          size="small"
          variant="tonal"
          :disabled="mutation.busy.value"
          @click="mutation.retry"
        >
          Повторить
        </v-btn>
      </template>
    </v-alert>
    <v-alert v-if="mutation.conflict.value" type="warning" density="compact">
      Версия стола изменилась, состояние перечитано.
    </v-alert>
    <v-alert v-if="finished" type="info" variant="tonal" density="compact">
      Стол завершён. Доступен только просмотр.
    </v-alert>

    <CardTableProgressBar :detail="props.detail" :current-user-id="props.currentUserId" @updated="onUpdated" />

    <div v-if="!finished" class="d-flex flex-wrap align-center ga-2">
      <v-btn v-if="canCreateToken" size="small" color="primary" variant="tonal" @click="tokenOpen = true">
        Создать фишку
      </v-btn>
      <v-btn v-if="canUntapMine" size="small" variant="tonal" :disabled="mutation.busy.value" @click="untapMine">
        Развернуть мои
      </v-btn>
      <v-btn v-if="canResetHand" size="small" variant="tonal" :disabled="mutation.busy.value" @click="resetOpen = true">
        Сбросить руку
      </v-btn>
      <v-spacer />
      <template v-if="isCurrentTurn && turnTargets.length > 0">
        <v-chip size="small" color="primary">Ваш ход</v-chip>
        <v-btn size="small" variant="tonal" @click="turnOpen = true">Передать ход</v-btn>
      </template>
    </div>

    <div v-if="props.detail.table.counters.length > 0 || canEditTableCounter" class="table-counters">
      <div class="text-subtitle-2 mb-1">Счётчики стола</div>
      <CardTableCounterEditor
        :detail="props.detail"
        target-type="table"
        :target-id="props.detail.table.id"
        :counters="props.detail.table.counters"
        :current-user-id="props.currentUserId"
        @updated="onUpdated"
      />
    </div>

    <div class="d-flex align-center ga-2">
      <span class="text-subtitle-2">Общие зоны</span>
    </div>
    <div class="board-zones">
      <template v-for="zone in tableZones" :key="zone.id">
        <CardTableStackZone
          v-if="zone.kind === 'stack'"
          :detail="props.detail"
          :zone="zone"
          :current-user-id="props.currentUserId"
          @push="onPushToStack"
          @pop="onPopFromStack"
          @stack-to-graveyard="onStackToGraveyard"
          @rotate="onRotate"
          @flip="onFlip"
          @transfer="onTransfer"
          @updated="onUpdated"
        />
        <CardTableZoneView
          v-else
          :detail="props.detail"
          :zone="zone"
          :current-user-id="props.currentUserId"
          @drop="onDrop"
          @shuffle="onShuffle"
          @draw="onDraw"
          @deal="onDeal"
          @rotate="onRotate"
          @flip="onFlip"
          @transfer="onTransfer"
          @updated="onUpdated"
        />
      </template>
      <span v-if="tableZones.length === 0" class="text-caption text-medium-emphasis">Общих зон нет</span>
    </div>

    <div v-for="group in seatZones" :key="group.seat.id" class="seat-board">
      <div class="d-flex align-center ga-2 mb-1">
        <span class="text-subtitle-2">{{ cardTablePresentationService.getSeatUserLabel(group.seat) }}</span>
        <v-chip size="x-small" variant="tonal">{{ cardTablePresentationService.getHandCountLabel(group.seat) }}</v-chip>
        <v-chip v-if="detail.table.turnSeatId === group.seat.id" size="x-small" color="primary" variant="tonal">
          Ход
        </v-chip>
      </div>
      <CardTableSeatCountersPanel
        :detail="props.detail"
        :seat="group.seat"
        :current-user-id="props.currentUserId"
        @updated="onUpdated"
      />
      <div class="board-zones mt-2">
        <CardTableZoneView
          v-for="zone in group.zones"
          :key="zone.id"
          :detail="props.detail"
          :zone="zone"
          :current-user-id="props.currentUserId"
          @drop="onDrop"
          @shuffle="onShuffle"
          @draw="onDraw"
          @deal="onDeal"
          @rotate="onRotate"
          @flip="onFlip"
          @transfer="onTransfer"
          @updated="onUpdated"
        />
        <span v-if="group.zones.length === 0" class="text-caption text-medium-emphasis">Зон нет</span>
      </div>
    </div>

    <CardTableTransferDialog
      v-model="dialogOpen"
      :title="dialogTitle"
      :targets="dialogTargets"
      @select="onTargetSelected"
    />
    <CardTableTurnPicker v-model="turnOpen" :targets="turnTargets" @select="onTurnSelected" />
    <CardTableTokenDialog
      v-model="tokenOpen"
      :detail="props.detail"
      :current-user-id="props.currentUserId"
      @updated="onUpdated"
    />
    <v-dialog v-model="resetOpen" max-width="420">
      <v-card>
        <v-card-title>Сбросить руку в кладбище</v-card-title>
        <v-card-text>
          <v-select
            v-model="resetGraveyardId"
            :items="ownGraveyards"
            item-title="title"
            item-value="id"
            label="Кладбище"
            density="compact"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="resetOpen = false">Отмена</v-btn>
          <v-btn color="primary" :disabled="resetGraveyardId === null" @click="confirmResetHand">Сбросить</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.board-zones {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 10px;
}

.seat-board {
  border-top: 1px solid rgba(128, 128, 128, 0.2);
  padding-top: 10px;
}
</style>
