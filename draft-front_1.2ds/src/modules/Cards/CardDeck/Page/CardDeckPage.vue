<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { useCurrentUser } from '@/modules/Core/User/init';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { CardDeckDetail } from '@/modules/Cards/CardDeck/Dto/CardDeckDetail';
import type { CardDeckEntryView } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryView';
import { getCardDecksApi, setCardDeckTitle } from '@/modules/Cards/CardDeck/init';
import { CardPreview, getManifestLookupService } from '@/modules/Cards/CardSet/init';
import CardDeckEditDialog from '@/modules/Cards/CardDeck/Component/CardDeckEditDialog.vue';
import CardDeckEntryEditor from '@/modules/Cards/CardDeck/Component/CardDeckEntryEditor.vue';
import CardDeckEntryPreviewDialog from '@/modules/Cards/CardDeck/Component/CardDeckEntryPreviewDialog.vue';
import { cardDeckCompositionService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckCompositionService';
import { cardDeckViewService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckViewService';

const props = defineProps<{ deckId: number | string }>();
const router = useRouter();
const { currentUser } = useCurrentUser();
const detail = ref<CardDeckDetail | null>(null);
const record = ref<RuleSetRecord | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const editOpen = ref(false);
const previewOpen = ref(false);
const previewEntry = ref<CardDeckEntryView | null>(null);
const editorDirty = ref(false);
let requestId = 0;

const numericDeckId = computed(() => Number(props.deckId));
const deck = computed(() => detail.value?.deck ?? null);
const manifest = computed(() => record.value?.manifest ?? null);
const isOwner = computed(() => deck.value !== null && currentUser.value?.id === deck.value.ownerId);
const typeDisabled = computed(() =>
  deck.value ? cardDeckViewService.isTypeDisabled(record.value, deck.value) : false,
);
const typeLabel = computed(() => (deck.value ? cardDeckViewService.getTypeLabel(record.value, deck.value) : ''));
const ownerLabel = computed(() =>
  deck.value ? cardDeckViewService.getOwnerLabel(deck.value, currentUser.value?.id) : '',
);
const warnings = computed<string[]>(() => {
  const list: string[] = [];
  if (cardDeckViewService.isRulesetDisabled(record.value)) list.push('Система правил выключена');
  if (deck.value && cardDeckViewService.isModeDisabled(record.value, deck.value.mode)) {
    list.push('Режим выключен');
  }

  return list;
});
const readOnlyRows = computed(() =>
  (detail.value?.entries ?? []).map((entry) => ({
    entry,
    previewDefinition: cardDeckCompositionService.getPreviewDefinition(entry),
    stale: cardDeckCompositionService.isStale(entry),
    staleReason: !entry.definition.active ? 'Карта выключена' : 'Набор выключен',
  })),
);

async function loadAll(): Promise<void> {
  const current = ++requestId;
  loading.value = true;
  error.value = null;
  try {
    const loaded = await getCardDecksApi().getDeck(numericDeckId.value);
    const loadedRecord = await getManifestLookupService().getRecord(loaded.deck.ruleset);
    if (current !== requestId) return;
    detail.value = loaded;
    record.value = loadedRecord;
    editorDirty.value = false;
    setCardDeckTitle(numericDeckId.value, loaded.deck.name);
  } catch (caught) {
    if (current !== requestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить колоду';
  } finally {
    if (current === requestId) loading.value = false;
  }
}

function openPreview(entry: CardDeckEntryView): void {
  previewEntry.value = entry;
  previewOpen.value = true;
}

function onReadOnlyRowClick(entry: CardDeckEntryView): void {
  openPreview(entry);
}

function onSaved(updated: CardDeckDetail): void {
  detail.value = updated;
  editorDirty.value = false;
}

function onUpdated(updated: CardDeckDetail['deck']): void {
  if (detail.value) {
    detail.value = { ...detail.value, deck: updated };
  }
  setCardDeckTitle(updated.id, updated.name);
}

async function deactivate(): Promise<void> {
  if (!deck.value) return;
  if (!window.confirm(`Выключить колоду «${deck.value.name}»?`)) return;
  try {
    await getCardDecksApi().deactivateDeck(deck.value.id);
    void router.push({ name: 'CardDecks' });
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось выключить колоду';
  }
}

function onDeactivated(): void {
  void router.push({ name: 'CardDecks' });
}

onBeforeRouteLeave(() => {
  if (!editorDirty.value) return true;

  return window.confirm('Уйти со страницы с несохранёнными изменениями состава?');
});

watch(
  () => props.deckId,
  () => {
    void loadAll();
  },
);

onMounted(loadAll);
</script>

<template>
  <v-container>
    <v-alert v-if="error" type="error" class="mb-4">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="loadAll">Повторить</v-btn>
      </template>
    </v-alert>

    <template v-if="deck && manifest">
      <div class="d-flex flex-wrap align-center ga-2 mb-3">
        <div>
          <h1 class="text-h5">{{ deck.name }}</h1>
          <div class="text-caption text-medium-emphasis">{{ typeLabel }} · {{ ownerLabel }}</div>
        </div>
        <v-spacer />
        <v-btn v-if="isOwner" variant="tonal" size="small" prepend-icon="mdi-pencil" @click="editOpen = true">
          Редактировать
        </v-btn>
        <v-btn
          v-if="isOwner"
          variant="text"
          size="small"
          color="error"
          prepend-icon="mdi-eye-off-outline"
          @click="deactivate"
        >
          Выключить
        </v-btn>
      </div>

      <v-alert v-for="warning in warnings" :key="warning" type="warning" density="compact" class="mb-3">
        {{ warning }}
      </v-alert>

      <v-progress-linear v-if="loading" class="mb-3" indeterminate />

      <CardDeckEntryEditor
        v-if="isOwner && !typeDisabled"
        :deck="deck"
        :entries="detail?.entries ?? []"
        :manifest="manifest"
        :disabled="typeDisabled"
        @saved="onSaved"
        @dirty="editorDirty = $event"
      />

      <template v-else>
        <div
          v-for="row in readOnlyRows"
          :key="row.entry.definitionId"
          class="card-deck-readonly__row"
          @click="onReadOnlyRowClick(row.entry)"
        >
          <div class="card-deck-readonly__preview">
            <CardPreview :definition="row.previewDefinition" :manifest="manifest" compact />
          </div>
          <div class="card-deck-readonly__meta">
            <div class="text-subtitle-2">{{ row.entry.definition.name }}</div>
            <div class="text-caption text-medium-emphasis">
              {{ row.entry.definition.form }} · {{ row.entry.setName }}
            </div>
            <v-chip v-if="row.stale" size="x-small" color="warning" variant="tonal">{{ row.staleReason }}</v-chip>
          </div>
          <div class="text-body-2">×{{ row.entry.count }}</div>
        </div>
        <div v-if="readOnlyRows.length === 0" class="text-center text-medium-emphasis pa-8">В колоде нет карт</div>
      </template>

      <CardDeckEditDialog v-model="editOpen" :deck="deck" @updated="onUpdated" @deactivated="onDeactivated" />
      <CardDeckEntryPreviewDialog v-model="previewOpen" :entry="previewEntry" :manifest="manifest" />
    </template>

    <div v-else-if="loading" class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate color="primary" />
    </div>
  </v-container>
</template>

<style scoped>
.card-deck-readonly__row {
  display: grid;
  grid-template-columns: minmax(180px, 240px) 1fr auto;
  gap: 12px;
  align-items: center;
  padding: 8px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 6px;
  margin-bottom: 8px;
  cursor: pointer;
}
</style>
