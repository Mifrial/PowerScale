<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import type { CardDeckDetail } from '@/modules/Cards/CardDeck/Dto/CardDeckDetail';
import type { CardDeckEntryInput } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryInput';
import type { CardDeckEntryView } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryView';
import { getCardDecksApi } from '@/modules/Cards/CardDeck/init';
import { CardPreview } from '@/modules/Cards/CardSet/init';
import { cardDeckCompositionService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckCompositionService';
import CardDeckCardPicker from '@/modules/Cards/CardDeck/Component/CardDeckCardPicker.vue';
import CardDeckEntryPreviewDialog from '@/modules/Cards/CardDeck/Component/CardDeckEntryPreviewDialog.vue';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

const props = defineProps<{
  deck: CardDeck;
  entries: CardDeckEntryView[];
  manifest: RuleSetManifest;
  disabled: boolean;
}>();

const emit = defineEmits<{
  saved: [detail: CardDeckDetail];
  dirty: [value: boolean];
}>();

const draft = ref<CardDeckEntryInput[]>([]);
const picked = ref<Record<number, { definition: CardDefinition; setName: string }>>({});
const pickerOpen = ref(false);
const previewOpen = ref(false);
const previewEntry = ref<CardDeckEntryView | null>(null);
const saving = ref(false);
const error = ref<string | null>(null);
const errorField = ref<string | null>(null);

const savedEntries = computed<CardDeckEntryInput[]>(() =>
  props.entries.map((entry) => ({ definitionId: entry.definitionId, count: entry.count })),
);
const entryViews = computed(() => new Map(props.entries.map((entry) => [entry.definitionId, entry])));
const isDirty = computed(() => !cardDeckCompositionService.isUnchanged(savedEntries.value, draft.value));
const rows = computed(() =>
  draft.value
    .map((entry) => {
      const view = entryViews.value.get(entry.definitionId);
      if (view) {
        return {
          definitionId: entry.definitionId,
          count: entry.count,
          definition: view.definition,
          previewDefinition: cardDeckCompositionService.getPreviewDefinition(view),
          setName: view.setName,
          setActive: view.setActive,
          stale: cardDeckCompositionService.isStale(view),
          staleReason: !view.definition.active ? 'Карта выключена' : 'Набор выключен',
        };
      }
      const added = picked.value[entry.definitionId];
      if (!added) return null;

      return {
        definitionId: entry.definitionId,
        count: entry.count,
        definition: added.definition,
        previewDefinition: cloneData(added.definition),
        setName: added.setName,
        setActive: true,
        stale: false,
        staleReason: '',
      };
    })
    .filter((row): row is NonNullable<typeof row> => row !== null),
);

function resetDraft(): void {
  draft.value = cardDeckCompositionService.toDraft(props.entries);
  picked.value = {};
  error.value = null;
  errorField.value = null;
}

watch(
  () => props.entries,
  () => {
    resetDraft();
  },
  { immediate: true },
);

watch(
  () => isDirty.value,
  (value) => emit('dirty', value),
);

function onAdd(card: CardDefinition, setName: string): void {
  if (props.disabled) return;
  picked.value = { ...picked.value, [card.id]: { definition: card, setName } };
  draft.value = cardDeckCompositionService.addEntry(draft.value, card.id, 1);
}

function onCountInput(definitionId: number, value: string | number): void {
  if (props.disabled) return;
  if (cardDeckCompositionService.normalizeCount(value) === null) return;
  draft.value = cardDeckCompositionService.updateCount(draft.value, definitionId, value, props.entries);
}

function onRemove(definitionId: number): void {
  if (props.disabled) return;
  draft.value = cardDeckCompositionService.removeEntry(draft.value, definitionId);
}

function openPreview(row: {
  definitionId: number;
  count: number;
  definition: CardDefinition;
  setName: string;
  setActive: boolean;
}): void {
  const view: CardDeckEntryView = {
    deckId: props.deck.id,
    definitionId: row.definitionId,
    count: row.count,
    definition: row.definition,
    setName: row.setName,
    setActive: row.setActive,
  };
  previewEntry.value = view;
  previewOpen.value = true;
}

function fieldFromFailure(caught: unknown): string | null {
  if (!(caught instanceof ActionFailure)) return null;
  const details = caught.details;
  if (typeof details !== 'object' || details === null || !('field' in details)) return null;

  return typeof details.field === 'string' ? details.field : null;
}

async function save(): Promise<void> {
  if (props.disabled || !isDirty.value || saving.value) return;
  saving.value = true;
  error.value = null;
  errorField.value = null;
  try {
    const detail = await getCardDecksApi().updateDeckEntries(
      cardDeckCompositionService.buildUpdateRequest(props.deck.id, draft.value),
    );
    emit('saved', detail);
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось сохранить состав колоды';
    errorField.value = fieldFromFailure(caught);
  } finally {
    saving.value = false;
  }
}

function cancel(): void {
  if (isDirty.value && !window.confirm('Сбросить несохранённые изменения состава?')) return;
  resetDraft();
}

function selectedIds(): number[] {
  return draft.value.map((entry) => entry.definitionId);
}
</script>

<template>
  <div class="d-flex flex-column ga-3">
    <v-alert v-if="props.disabled" type="warning" density="compact">
      Система правил или режим колоды выключены: состав доступен только для просмотра.
    </v-alert>
    <v-alert v-if="error" type="error" density="compact">
      {{ error }}
      <span v-if="errorField"> ({{ errorField }})</span>
      <template #append>
        <v-btn size="small" variant="tonal" :loading="saving" @click="save">Повторить</v-btn>
      </template>
    </v-alert>

    <div
      v-for="row in rows"
      :key="row.definitionId"
      class="card-deck-editor__row"
      :class="{ 'card-deck-editor__row--stale': row.stale }"
    >
      <div class="card-deck-editor__preview" @click="openPreview(row)">
        <CardPreview :definition="row.previewDefinition" :manifest="props.manifest" compact />
      </div>
      <div class="card-deck-editor__meta">
        <div class="text-subtitle-2">{{ row.definition.name }}</div>
        <div class="text-caption text-medium-emphasis">{{ row.definition.form }} · {{ row.setName }}</div>
        <v-chip v-if="row.stale" size="x-small" color="warning" variant="tonal">{{ row.staleReason }}</v-chip>
      </div>
      <v-text-field
        :model-value="String(row.count)"
        type="number"
        min="1"
        label="Количество"
        density="compact"
        hide-details
        class="card-deck-editor__count"
        :disabled="props.disabled || row.stale"
        @update:model-value="(value) => onCountInput(row.definitionId, value)"
      />
      <v-btn
        v-if="!props.disabled"
        icon="mdi-delete-outline"
        size="small"
        variant="text"
        color="error"
        title="Убрать"
        @click="onRemove(row.definitionId)"
      />
    </div>

    <div v-if="rows.length === 0" class="text-center text-medium-emphasis pa-4">В колоде пока нет карт</div>

    <div v-if="!props.disabled" class="d-flex align-center ga-2">
      <v-btn variant="tonal" color="primary" prepend-icon="mdi-plus" @click="pickerOpen = true">Добавить карту</v-btn>
      <v-spacer />
      <v-btn variant="text" :disabled="saving" @click="cancel">Отмена</v-btn>
      <v-btn color="primary" :disabled="!isDirty || saving" :loading="saving" @click="save"> Сохранить </v-btn>
    </div>

    <CardDeckCardPicker
      v-model="pickerOpen"
      :ruleset="props.deck.ruleset"
      :manifest="props.manifest"
      :selected-ids="selectedIds()"
      @add="onAdd"
    />
    <CardDeckEntryPreviewDialog v-model="previewOpen" :entry="previewEntry" :manifest="props.manifest" />
  </div>
</template>

<style scoped>
.card-deck-editor__row {
  display: grid;
  grid-template-columns: minmax(180px, 240px) 1fr 120px auto;
  gap: 12px;
  align-items: center;
  padding: 8px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 6px;
}

.card-deck-editor__row--stale {
  border-color: rgb(var(--v-theme-warning));
  background: rgba(var(--v-theme-warning), 0.08);
}

.card-deck-editor__preview,
.card-deck-editor__meta {
  cursor: pointer;
}
</style>
