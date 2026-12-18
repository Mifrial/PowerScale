<script setup lang="ts">
import { computed, inject, onMounted, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import { getCardDecksApi } from '@/modules/Cards/CardDeck/init';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { cardTableCommandService } from '@/modules/Cards/CardTable/Service/Instance/cardTableCommandService';
import { CARD_TABLE_SWITCHING_KEY } from '@/modules/Cards/CardTable/Constant/CardTableSwitchingKey';

const props = defineProps<{
  detail: CardTableDetail;
  seatId: number;
  currentUserId: number | null;
}>();

const emit = defineEmits<{
  saved: [detail: CardTableDetail];
  error: [message: string];
}>();

const decks = ref<CardDeck[]>([]);
const selected = ref<number | null>(null);
const loading = ref(false);
const saving = ref(false);
const error = ref<string | null>(null);

const deckItems = computed(() =>
  decks.value.map((deck) => ({
    title: `${deck.name}${deck.ownerId === props.currentUserId ? ' (моя)' : ' (чужая)'}`,
    value: deck.id,
  })),
);
const currentSeat = computed(() => props.detail.seats.find((seat) => seat.id === props.seatId) ?? null);
const switching = inject(CARD_TABLE_SWITCHING_KEY, null);
const isSwitching = computed(() => switching?.value === true);

async function loadDecks(): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    const page = await getCardDecksApi().findDecks({
      ruleset: props.detail.table.ruleset,
      mode: props.detail.table.mode,
      limit: 100,
      offset: 0,
    });
    decks.value = page.items;
    selected.value = currentSeat.value?.deckId ?? null;
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить колоды';
  } finally {
    loading.value = false;
  }
}

async function save(): Promise<void> {
  if (isSwitching.value) return;
  saving.value = true;
  error.value = null;
  try {
    const request = cardTableCommandService.buildSetSeatDeckRequest(props.detail, props.seatId, selected.value);
    const updated = await getCardTableApi().setSeatDeck(request);
    emit('saved', updated);
  } catch (caught) {
    const message = caught instanceof ActionFailure ? caught.message : 'Не удалось выбрать деку';
    error.value = message;
    emit('error', message);
  } finally {
    saving.value = false;
  }
}

watch(
  () => [props.seatId, props.detail.table.version],
  () => {
    selected.value = currentSeat.value?.deckId ?? null;
  },
);

onMounted(() => {
  void loadDecks();
});
</script>

<template>
  <v-card variant="outlined">
    <v-card-title>Дека стула</v-card-title>
    <v-card-text class="d-flex flex-column ga-3">
      <v-alert v-if="error" type="error" density="compact">
        {{ error }}
        <template #append>
          <v-btn size="small" variant="tonal" @click="loadDecks">Повторить</v-btn>
        </template>
      </v-alert>
      <v-select
        v-model="selected"
        :items="deckItems"
        label="Дека той же системы и режима"
        clearable
        :loading="loading"
        density="comfortable"
      />
      <div class="d-flex align-center">
        <v-btn size="small" variant="tonal" :disabled="loading" @click="loadDecks">Обновить список</v-btn>
        <v-spacer />
        <v-btn color="primary" size="small" :loading="saving" :disabled="loading || isSwitching" @click="save">
          Сохранить деку
        </v-btn>
      </div>
    </v-card-text>
  </v-card>
</template>
