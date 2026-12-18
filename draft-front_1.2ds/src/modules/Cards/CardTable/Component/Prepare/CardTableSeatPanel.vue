<script setup lang="ts">
import { computed, inject, ref, watch } from 'vue';
import { displayName } from '@/modules/Core/User/init';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { useCardTableUserPicker } from '@/modules/Cards/CardTable/Composables/useCardTableUserPicker';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';

const props = defineProps<{
  detail: CardTableDetail;
  currentUserId: number | null;
  decks: CardDeck[];
}>();

const emit = defineEmits<{
  join: [seatId: number];
  leave: [];
  addSeat: [position: number, reservedUserId: number | null];
  removeSeat: [seatId: number];
  setReservation: [seatId: number, reservedUserId: number | null];
}>();

const picker = useCardTableUserPicker();
const reservationOpen = ref(false);
const reservationSeatId = ref(0);
const reservationUserId = ref<number | null>(null);
const addOpen = ref(false);
const addPosition = ref(2);
const addReservedUserId = ref<number | null>(null);

const seats = computed(() => props.detail.seats);
const deckMap = computed(() => new Map(props.decks.map((deck) => [deck.id, deck])));
const isHost = computed(() => props.detail.access === 'host' && props.currentUserId === props.detail.table.hostId);
const preparing = computed(() => props.detail.table.status === 'preparing');
const canAddSeat = computed(() => isHost.value && preparing.value && seats.value.length < 6);
const userItems = computed(() =>
  picker.users.value.map((user) => ({ title: displayName(user.name, user.surname, user.login), value: user.id })),
);
const availablePositions = computed(() => {
  const taken = new Set(seats.value.map((seat) => seat.position));
  const positions: number[] = [];
  for (let position = 1; position <= 6; position += 1) {
    if (!taken.has(position)) positions.push(position);
  }

  return positions.map((position) => ({ title: `Позиция ${position}`, value: position }));
});
const ownSeat = computed(() => {
  if (props.detail.mySeatId !== null) {
    const byActive = seats.value.find((seat) => seat.id === props.detail.mySeatId);
    if (byActive) return byActive;
  }

  return seats.value.find((seat) => seat.userId === props.currentUserId) ?? null;
});
const isHotSeat = computed(() => props.detail.table.hotSeat);
const switching = inject(CARD_TABLE_SWITCHING_KEY, null);
const isSwitching = computed(() => switching?.value === true);

watch(isSwitching, (value) => {
  if (!value) return;
  reservationOpen.value = false;
  addOpen.value = false;
});

function canJoin(seat: CardTableSeat): boolean {
  return cardTableViewService.canJoinSeat(props.detail, seat, props.currentUserId);
}

function canRemoveSeat(seat: CardTableSeat): boolean {
  if (!isHost.value || !preparing.value || seat.position === 1 || seats.value.length <= 2) return false;

  return props.detail.table.hotSeat || seat.userId === null;
}

function openReservation(seat: CardTableSeat): void {
  reservationSeatId.value = seat.id;
  reservationUserId.value = seat.reservedUserId;
  reservationOpen.value = true;
  void picker.searchNow('');
}

function saveReservation(): void {
  emit('setReservation', reservationSeatId.value, reservationUserId.value);
  reservationOpen.value = false;
}

function openAdd(): void {
  addPosition.value = availablePositions.value[0]?.value ?? 2;
  addReservedUserId.value = null;
  addOpen.value = true;
  void picker.searchNow('');
}

function saveAdd(): void {
  emit('addSeat', addPosition.value, props.detail.table.hotSeat ? null : addReservedUserId.value);
  addOpen.value = false;
}
</script>

<template>
  <v-card variant="outlined">
    <v-card-title class="d-flex align-center ga-2">
      <span>Стулья</span>
      <v-spacer />
      <v-btn v-if="canAddSeat" size="small" variant="tonal" prepend-icon="mdi-plus" @click="openAdd">
        Добавить стул
      </v-btn>
    </v-card-title>
    <v-list density="compact">
      <v-list-item v-for="seat in seats" :key="seat.id">
        <template #prepend>
          <v-avatar size="28" variant="tonal">{{ seat.position }}</v-avatar>
        </template>
        <v-list-item-title>{{ cardTablePresentationService.getSeatUserLabel(seat, isHotSeat) }}</v-list-item-title>
        <v-list-item-subtitle>
          <template v-if="!isHotSeat">
            {{ seat.reservedUserId !== null ? `Резерв #${seat.reservedUserId}` : 'Без резерва' }}
          </template>
          <template v-if="seat.deckId !== null">
            ·
            {{
              cardTablePresentationService.getDeckLabel(deckMap.get(seat.deckId) ?? null, seat.deckId, currentUserId)
            }}
          </template>
        </v-list-item-subtitle>
        <template #append>
          <div class="d-flex align-center ga-1">
            <v-btn v-if="canJoin(seat)" size="small" color="primary" variant="tonal" @click="emit('join', seat.id)">
              Занять стул
            </v-btn>
            <v-btn
              v-if="!isHotSeat && ownSeat && ownSeat.id === seat.id && !seat.isHost"
              size="small"
              variant="text"
              @click="emit('leave')"
            >
              Выйти
            </v-btn>
            <template v-if="!isHotSeat && isHost && preparing && seat.position !== 1 && seat.userId === null">
              <v-btn size="small" variant="text" @click="openReservation(seat)">Резерв</v-btn>
            </template>
            <v-btn
              v-if="canRemoveSeat(seat)"
              icon="mdi-trash-can-outline"
              size="small"
              variant="text"
              title="Удалить стул"
              @click="emit('removeSeat', seat.id)"
            />
          </div>
        </template>
      </v-list-item>
    </v-list>

    <v-dialog v-model="reservationOpen" max-width="440">
      <v-card>
        <v-card-title>Резерв стула</v-card-title>
        <v-card-text>
          <v-select
            v-model="reservationUserId"
            :items="userItems"
            label="Пользователь"
            clearable
            :loading="picker.loading.value"
            @update:search="picker.search"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="reservationOpen = false">Отмена</v-btn>
          <v-btn color="primary" @click="saveReservation">Сохранить</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="addOpen" max-width="440">
      <v-card>
        <v-card-title>Новый стул</v-card-title>
        <v-card-text class="d-flex flex-column ga-3">
          <v-select v-model="addPosition" :items="availablePositions" label="Позиция" />
          <v-select
            v-if="!isHotSeat"
            v-model="addReservedUserId"
            :items="userItems"
            label="Резерв (необязательно)"
            clearable
            :loading="picker.loading.value"
            @update:search="picker.search"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="addOpen = false">Отмена</v-btn>
          <v-btn color="primary" :disabled="availablePositions.length === 0" @click="saveAdd">Добавить</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-card>
</template>
