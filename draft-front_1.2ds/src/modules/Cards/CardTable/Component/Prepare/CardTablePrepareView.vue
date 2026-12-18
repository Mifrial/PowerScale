<script setup lang="ts">
import { computed, inject, onMounted, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { getCardDecksApi } from '@/modules/Cards/CardDeck/init';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';
import CardTableSeatPanel from '@/modules/Cards/CardTable/Component/Prepare/CardTableSeatPanel.vue';
import CardTableDeckPicker from '@/modules/Cards/CardTable/Component/Prepare/CardTableDeckPicker.vue';
import TableSetupEditor from '@/modules/Cards/CardTable/Component/Prepare/TableSetupEditor.vue';

const props = defineProps<{
  detail: CardTableDetail;
  currentUserId: number | null;
}>();

const emit = defineEmits<{ updated: [detail: CardTableDetail] }>();
const error = ref<string | null>(null);
const decks = ref<CardDeck[]>([]);
const decksLoading = ref(false);
const decksError = ref<string | null>(null);
const pending = ref<(() => Promise<void>) | null>(null);
const switching = inject(CARD_TABLE_SWITCHING_KEY, null);

const activeSeat = computed(() => {
  if (props.detail.mySeatId !== null) {
    const byActive = props.detail.seats.find((seat) => seat.id === props.detail.mySeatId);
    if (byActive) return byActive;
  }
  if (props.currentUserId == null) return null;

  return props.detail.seats.find((seat) => seat.userId === props.currentUserId) ?? null;
});
const canEditActiveSeat = computed(
  () =>
    activeSeat.value !== null &&
    cardTableViewService.canEditSeat(props.detail, activeSeat.value.id, props.currentUserId),
);
const isHost = computed(() => props.detail.access === 'host' && props.currentUserId === props.detail.table.hostId);

async function run(action: () => Promise<CardTableDetail>): Promise<void> {
  if (switching?.value === true) return;
  error.value = null;
  pending.value = async () => {
    await run(action);
  };
  try {
    const updated = await action();
    pending.value = null;
    emit('updated', updated);
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось выполнить действие';
  }
}

function join(seatId: number): void {
  void run(() =>
    getCardTableApi().joinTable({
      id: props.detail.table.id,
      seatId,
      expectedVersion: props.detail.table.version,
    }),
  );
}

function leave(): void {
  void run(() =>
    getCardTableApi().leaveTable({ id: props.detail.table.id, expectedVersion: props.detail.table.version }),
  );
}

function addSeat(position: number, reservedUserId: number | null): void {
  const request = cardTableCommandService.buildAddSeatRequest(props.detail, position, reservedUserId);
  void run(() => getCardTableApi().addSeat(request));
}

function removeSeat(seatId: number): void {
  const request = cardTableCommandService.buildRemoveSeatRequest(props.detail, seatId);
  void run(() => getCardTableApi().removeSeat(request));
}

function setReservation(seatId: number, reservedUserId: number | null): void {
  void run(() =>
    getCardTableApi().setReservation({
      id: props.detail.table.id,
      seatId,
      reservedUserId,
      expectedVersion: props.detail.table.version,
    }),
  );
}

function onUpdated(updated: CardTableDetail): void {
  error.value = null;
  emit('updated', updated);
}

async function loadDecks(): Promise<void> {
  decksLoading.value = true;
  decksError.value = null;
  try {
    const page = await getCardDecksApi().findDecks({
      ruleset: props.detail.table.ruleset,
      mode: props.detail.table.mode,
      limit: 100,
      offset: 0,
    });
    decks.value = page.items;
  } catch (caught) {
    decks.value = [];
    decksError.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить колоды';
  } finally {
    decksLoading.value = false;
  }
}

watch(
  () => [props.detail.table.ruleset, props.detail.table.mode],
  () => {
    void loadDecks();
  },
);
onMounted(() => {
  void loadDecks();
});

function retry(): void {
  if (pending.value) void pending.value();
}
</script>

<template>
  <div class="pa-3 d-flex flex-column ga-3">
    <v-alert v-if="error" type="error">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="retry">Повторить</v-btn>
      </template>
    </v-alert>
    <v-alert v-if="decksError" type="warning" density="compact">
      {{ decksError }}
      <template #append>
        <v-btn size="small" variant="tonal" :loading="decksLoading" @click="loadDecks">Повторить</v-btn>
      </template>
    </v-alert>
    <v-row>
      <v-col cols="12" md="6">
        <CardTableSeatPanel
          :detail="detail"
          :current-user-id="currentUserId"
          :decks="decks"
          @join="join"
          @leave="leave"
          @add-seat="addSeat"
          @remove-seat="removeSeat"
          @set-reservation="setReservation"
        />
      </v-col>
      <v-col cols="12" md="6" class="d-flex flex-column ga-3">
        <template v-if="activeSeat && canEditActiveSeat">
          <CardTableDeckPicker
            :detail="detail"
            :seat-id="activeSeat.id"
            :current-user-id="currentUserId"
            @saved="onUpdated"
          />
          <TableSetupEditor :detail="detail" scope="seat" :seat-id="activeSeat.id" @saved="onUpdated" />
        </template>
        <TableSetupEditor v-if="isHost" :detail="detail" scope="table" :seat-id="null" @saved="onUpdated" />
        <v-alert v-if="detail.access === 'open' && !detail.table.hotSeat" type="info" variant="tonal" density="compact">
          Это подготовительный просмотр стола. Выберите свободный стул слева, чтобы участвовать.
        </v-alert>
      </v-col>
    </v-row>
  </div>
</template>
