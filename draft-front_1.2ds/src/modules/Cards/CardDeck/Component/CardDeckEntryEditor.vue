<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { ManifestDeckSection } from '@/modules/Cards/Card/Dto/ManifestDeckSection';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import type { CardDeckDetail } from '@/modules/Cards/CardDeck/Dto/CardDeckDetail';
import type { CardDeckEntryInput } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryInput';
import type { CardDeckEntryView } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryView';
import { getCardDecksApi } from '@/modules/Cards/CardDeck/init';
import { cardDeckCompositionService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckCompositionService';
import CardDeckCardPicker from '@/modules/Cards/CardDeck/Component/CardDeckCardPicker.vue';
import CardDeckCardPreviewDialog from '@/modules/Cards/CardDeck/Component/CardDeckCardPreviewDialog.vue';
import CardDeckEntryRow from '@/modules/Cards/CardDeck/Component/CardDeckEntryRow.vue';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

const props = defineProps<{
  deck: CardDeck;
  entries: CardDeckEntryView[];
  manifest: RuleSetManifest;
  disabled: boolean;
}>();

const emit = defineEmits<{
  saved: [detail: CardDeckDetail];
  cancelled: [];
  dirty: [value: boolean];
}>();

const draft = ref<CardDeckEntryInput[]>([]);
const picked = ref<Record<number, { definition: CardDefinition; setName: string }>>({});
const pickerOpen = ref(false);
const pickerSection = ref<ManifestDeckSection | null>(null);
const previewOpen = ref(false);
const previewEntry = ref<CardDeckEntryView | null>(null);
const saving = ref(false);
const error = ref<string | null>(null);
const errorField = ref<string | null>(null);

const deckConfig = computed(() => cardDeckCompositionService.getDeckConfig(props.manifest, props.deck.mode));
const sections = computed(() => deckConfig.value?.sections ?? []);
const savedEntries = computed<CardDeckEntryInput[]>(() =>
  props.entries.map((entry) => ({
    definitionId: entry.definitionId,
    count: entry.count,
    sectionCode: entry.sectionCode ?? null,
  })),
);
const presentIds = computed(() => draft.value.map((entry) => entry.definitionId));
const entryViews = computed(() => new Map(props.entries.map((entry) => [entry.definitionId, entry])));
const isDirty = computed(() => !cardDeckCompositionService.isUnchanged(savedEntries.value, draft.value));
const previewDefinition = computed(() =>
  previewEntry.value ? cardDeckCompositionService.getPreviewDefinition(previewEntry.value) : null,
);
const rows = computed(() =>
  draft.value
    .map((entry) => {
      const view = entryViews.value.get(entry.definitionId);
      if (view) {
        return {
          definitionId: entry.definitionId,
          count: entry.count,
          sectionCode: entry.sectionCode ?? view.sectionCode ?? null,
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
        sectionCode: entry.sectionCode ?? null,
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

function openPicker(section: ManifestDeckSection | null = null): void {
  pickerSection.value = section;
  pickerOpen.value = true;
}

function onAdd(card: CardDefinition, setName: string): void {
  if (props.disabled) return;
  picked.value = { ...picked.value, [card.id]: { definition: card, setName } };
  draft.value = cardDeckCompositionService.addEntry(draft.value, card.id, 1, pickerSection.value?.code ?? null);
}

function rowsForSection(sectionCode: string | null): typeof rows.value {
  if (sectionCode === null) return rows.value.filter((row) => (row.sectionCode ?? null) === null);

  return rows.value.filter((row) => row.sectionCode === sectionCode);
}

function sectionCount(sectionCode: string): number {
  return cardDeckCompositionService.sectionCount(draft.value, sectionCode);
}

function maxCountFor(section: ManifestDeckSection | null, definition: CardDefinition): number | undefined {
  if (section === null) return undefined;
  const uniqueField = deckConfig.value?.uniqueField;
  if (uniqueField && definition.fields[uniqueField] === true) return 1;

  return section.maxCopies;
}

function onCountInput(definitionId: number, value: number | null): void {
  if (props.disabled || value === null) return;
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
  sectionCode?: string | null;
  definition: CardDefinition;
  setName: string;
  setActive: boolean;
}): void {
  const view: CardDeckEntryView = {
    deckId: props.deck.id,
    definitionId: row.definitionId,
    count: row.count,
    sectionCode: row.sectionCode ?? null,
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
  emit('cancelled');
}

function selectedIds(): number[] {
  return draft.value.map((entry) => entry.definitionId);
}
</script>

<template>
  <Teleport to="#editor-actions" defer>
    <template v-if="!props.disabled">
      <v-btn
        color="primary"
        variant="tonal"
        size="small"
        prepend-icon="mdi-content-save-outline"
        :disabled="!isDirty || saving"
        :loading="saving"
        @click="save"
      >
        Сохранить
      </v-btn>
      <v-btn variant="text" size="small" :disabled="saving" @click="cancel">Отмена</v-btn>
    </template>
  </Teleport>

  <div class="d-flex flex-column ga-4">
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

    <template v-if="deckConfig">
      <section v-for="section in sections" :key="section.code" class="card-deck-editor__section">
        <div class="d-flex flex-wrap align-center ga-2 mb-2">
          <div class="text-subtitle-2">{{ section.title }}</div>
          <v-chip
            size="x-small"
            variant="tonal"
            :color="sectionCount(section.code) >= section.min ? 'success' : 'warning'"
          >
            {{ sectionCount(section.code) }} / {{ section.min }}–{{ section.max }}
          </v-chip>
          <v-spacer />
          <v-btn
            v-if="!props.disabled"
            size="small"
            variant="tonal"
            prepend-icon="mdi-plus"
            @click="openPicker(section)"
          >
            Добавить
          </v-btn>
        </div>
        <v-list v-if="rowsForSection(section.code).length > 0" density="compact" class="card-deck-editor__list pa-0">
          <CardDeckEntryRow
            v-for="row in rowsForSection(section.code)"
            :key="row.definitionId"
            :name="row.definition.name"
            :set-name="row.setName"
            :count="row.count"
            :stale="row.stale"
            :stale-reason="row.staleReason"
            :editable="!props.disabled"
            :count-disabled="props.disabled || row.stale"
            :max-count="maxCountFor(section, row.definition)"
            @preview="openPreview(row)"
            @remove="onRemove(row.definitionId)"
            @update:count="(value) => onCountInput(row.definitionId, value)"
          />
        </v-list>
        <div v-if="rowsForSection(section.code).length === 0" class="text-caption text-medium-emphasis pa-2">
          Секция пуста
        </div>
      </section>
      <section v-if="rowsForSection(null).length > 0" class="card-deck-editor__section">
        <div class="text-subtitle-2 mb-2">Без секции</div>
        <v-list density="compact" class="card-deck-editor__list pa-0">
          <CardDeckEntryRow
            v-for="row in rowsForSection(null)"
            :key="row.definitionId"
            :name="row.definition.name"
            :set-name="row.setName"
            :count="row.count"
            :stale="row.stale"
            :stale-reason="row.staleReason"
            :editable="!props.disabled"
            :count-disabled="props.disabled || row.stale"
            :max-count="maxCountFor(null, row.definition)"
            @preview="openPreview(row)"
            @remove="onRemove(row.definitionId)"
            @update:count="(value) => onCountInput(row.definitionId, value)"
          />
        </v-list>
      </section>
    </template>
    <template v-else>
      <v-list v-if="rows.length > 0" density="compact" class="card-deck-editor__list pa-0">
        <CardDeckEntryRow
          v-for="row in rows"
          :key="row.definitionId"
          :name="row.definition.name"
          :set-name="row.setName"
          :count="row.count"
          :stale="row.stale"
          :stale-reason="row.staleReason"
          :editable="!props.disabled"
          :count-disabled="props.disabled || row.stale"
          @preview="openPreview(row)"
          @remove="onRemove(row.definitionId)"
          @update:count="(value) => onCountInput(row.definitionId, value)"
        />
      </v-list>
      <div v-if="rows.length === 0" class="text-body-2 text-medium-emphasis pa-4 text-center">
        В колоде пока нет карт
      </div>
      <div v-if="!props.disabled" class="d-flex align-center ga-2">
        <v-btn variant="tonal" color="primary" prepend-icon="mdi-plus" @click="openPicker(null)">
          Добавить карту
        </v-btn>
      </div>
    </template>

    <CardDeckCardPicker
      v-model="pickerOpen"
      :ruleset="props.deck.ruleset"
      :mode="props.deck.mode"
      :manifest="props.manifest"
      :selected-ids="selectedIds()"
      :section="pickerSection"
      :present-definition-ids="presentIds"
      @add="onAdd"
    />
    <CardDeckCardPreviewDialog v-model="previewOpen" :definition="previewDefinition" :manifest="props.manifest" />
  </div>
</template>

<style scoped>
.card-deck-editor__list {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
  border-radius: 8px;
}
</style>
