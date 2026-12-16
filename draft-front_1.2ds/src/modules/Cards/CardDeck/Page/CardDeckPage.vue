<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { useCurrentUser } from '@/modules/Core/User/init';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { CardDeckDetail } from '@/modules/Cards/CardDeck/Dto/CardDeckDetail';
import type { CardDeckEntryView } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryView';
import { getCardDecksApi, setCardDeckTitle } from '@/modules/Cards/CardDeck/init';
import { getManifestLookupService } from '@/modules/Cards/CardSet/init';
import CardDeckCardPreviewDialog from '@/modules/Cards/CardDeck/Component/CardDeckCardPreviewDialog.vue';
import CardDeckEditDialog from '@/modules/Cards/CardDeck/Component/CardDeckEditDialog.vue';
import CardDeckEntryEditor from '@/modules/Cards/CardDeck/Component/CardDeckEntryEditor.vue';
import CardDeckEntryRow from '@/modules/Cards/CardDeck/Component/CardDeckEntryRow.vue';
import { cardDeckCompositionService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckCompositionService';
import { cardDeckViewService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckViewService';

const props = defineProps<{ deckId: number | string }>();
const router = useRouter();
const { currentUser } = useCurrentUser();
const detail = ref<CardDeckDetail | null>(null);
const record = ref<RuleSetRecord | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const editing = ref(false);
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
const warnings = computed<string[]>(() => {
  const list: string[] = [];
  if (cardDeckViewService.isRulesetDisabled(record.value)) list.push('Система правил выключена');
  if (deck.value && cardDeckViewService.isModeDisabled(record.value, deck.value.mode)) {
    list.push('Режим выключен');
  }

  return list;
});
const isDraft = computed(() => {
  if (!detail.value || !manifest.value) return false;

  return !cardDeckCompositionService.isComplete(
    manifest.value,
    detail.value.deck.mode,
    detail.value.entries.map((entry) => ({
      definitionId: entry.definitionId,
      count: entry.count,
      sectionCode: entry.sectionCode ?? null,
    })),
  );
});
const deckConfig = computed(() =>
  manifest.value && deck.value ? cardDeckCompositionService.getDeckConfig(manifest.value, deck.value.mode) : null,
);
const readOnlyRows = computed(() =>
  (detail.value?.entries ?? []).map((entry) => ({
    entry,
    previewDefinition: cardDeckCompositionService.getPreviewDefinition(entry),
    stale: cardDeckCompositionService.isStale(entry),
    staleReason: !entry.definition.active ? 'Карта выключена' : 'Набор выключен',
  })),
);
const readOnlySections = computed(() =>
  (deckConfig.value?.sections ?? []).map((section) => ({
    section,
    rows: readOnlyRows.value.filter((row) => (row.entry.sectionCode ?? null) === section.code),
  })),
);
const unsectionedReadOnlyRows = computed(() =>
  readOnlyRows.value.filter((row) => (row.entry.sectionCode ?? null) === null),
);
const previewDefinition = computed(() =>
  previewEntry.value ? cardDeckCompositionService.getPreviewDefinition(previewEntry.value) : null,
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
    editing.value = false;
    editorDirty.value = false;
    setCardDeckTitle(numericDeckId.value, loaded.deck.name);
  } catch (caught) {
    if (current !== requestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить колоду';
  } finally {
    if (current === requestId) loading.value = false;
  }
}

function sectionCount(rows: { entry: CardDeckEntryView }[]): number {
  return rows.reduce((sum, row) => sum + row.entry.count, 0);
}

function startEditing(): void {
  editorDirty.value = false;
  editing.value = true;
}

function openPreview(entry: CardDeckEntryView): void {
  previewEntry.value = entry;
  previewOpen.value = true;
}

function onSaved(updated: CardDeckDetail): void {
  detail.value = updated;
  editorDirty.value = false;
  editing.value = false;
}

function onCancelled(): void {
  editorDirty.value = false;
  editing.value = false;
}

function onUpdated(updated: CardDeckDetail['deck']): void {
  if (detail.value) {
    detail.value = { ...detail.value, deck: updated };
  }
  setCardDeckTitle(updated.id, updated.name);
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
    <Teleport to="#editor-actions" defer>
      <template v-if="deck && manifest && isOwner && !editing">
        <v-btn
          v-if="!typeDisabled"
          variant="tonal"
          color="primary"
          size="small"
          prepend-icon="mdi-pencil"
          @click="startEditing"
        >
          Редактировать
        </v-btn>
        <v-btn variant="tonal" size="small" prepend-icon="mdi-cog-outline" @click="editOpen = true"> Настройки </v-btn>
      </template>
    </Teleport>

    <v-alert v-if="error" type="error" class="mb-4">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="loadAll">Повторить</v-btn>
      </template>
    </v-alert>

    <template v-if="deck && manifest">
      <v-alert v-if="isDraft" type="warning" density="compact" class="mb-3">
        Колода не заполнена по секциям — черновик нельзя выбрать для стола.
      </v-alert>
      <v-alert v-for="warning in warnings" :key="warning" type="warning" density="compact" class="mb-3">
        {{ warning }}
      </v-alert>

      <v-progress-linear v-if="loading" class="mb-3" indeterminate />

      <CardDeckEntryEditor
        v-if="isOwner && !typeDisabled && editing"
        :deck="deck"
        :entries="detail?.entries ?? []"
        :manifest="manifest"
        :disabled="typeDisabled"
        @saved="onSaved"
        @cancelled="onCancelled"
        @dirty="editorDirty = $event"
      />

      <template v-else>
        <div v-if="readOnlySections.length > 0" class="d-flex flex-column ga-4">
          <section v-for="group in readOnlySections" :key="group.section.code">
            <div class="d-flex flex-wrap align-center ga-2 mb-2">
              <div class="text-subtitle-2">{{ group.section.title }}</div>
              <v-chip
                size="x-small"
                variant="tonal"
                :color="sectionCount(group.rows) >= group.section.min ? 'success' : 'warning'"
              >
                {{ sectionCount(group.rows) }} / {{ group.section.min }}–{{ group.section.max }}
              </v-chip>
            </div>
            <v-list v-if="group.rows.length > 0" density="compact" class="card-deck-view__list pa-0">
              <CardDeckEntryRow
                v-for="row in group.rows"
                :key="row.entry.definitionId"
                :name="row.entry.definition.name"
                :set-name="row.entry.setName"
                :count="row.entry.count"
                :stale="row.stale"
                :stale-reason="row.staleReason"
                @preview="openPreview(row.entry)"
              />
            </v-list>
            <div v-else class="text-caption text-medium-emphasis pa-2">Секция пуста</div>
          </section>
          <section v-if="unsectionedReadOnlyRows.length > 0">
            <div class="text-subtitle-2 mb-2">Без секции</div>
            <v-list density="compact" class="card-deck-view__list pa-0">
              <CardDeckEntryRow
                v-for="row in unsectionedReadOnlyRows"
                :key="row.entry.definitionId"
                :name="row.entry.definition.name"
                :set-name="row.entry.setName"
                :count="row.entry.count"
                :stale="row.stale"
                :stale-reason="row.staleReason"
                @preview="openPreview(row.entry)"
              />
            </v-list>
          </section>
        </div>
        <template v-else>
          <v-list v-if="readOnlyRows.length > 0" density="compact" class="card-deck-view__list pa-0">
            <CardDeckEntryRow
              v-for="row in readOnlyRows"
              :key="row.entry.definitionId"
              :name="row.entry.definition.name"
              :set-name="row.entry.setName"
              :count="row.entry.count"
              :stale="row.stale"
              :stale-reason="row.staleReason"
              @preview="openPreview(row.entry)"
            />
          </v-list>
          <div v-else class="text-body-2 text-medium-emphasis text-center pa-8">В колоде нет карт</div>
        </template>
      </template>

      <CardDeckEditDialog v-model="editOpen" :deck="deck" @updated="onUpdated" @deactivated="onDeactivated" />
      <CardDeckCardPreviewDialog v-model="previewOpen" :definition="previewDefinition" :manifest="manifest" />
    </template>

    <div v-else-if="loading" class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate color="primary" />
    </div>
  </v-container>
</template>

<style scoped>
.card-deck-view__list {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
}
</style>
