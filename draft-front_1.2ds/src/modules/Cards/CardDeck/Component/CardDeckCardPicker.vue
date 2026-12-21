<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import SlidePanel from '@/modules/Core/UI/Component/SlidePanel.vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { ManifestDeckSection } from '@/modules/Cards/Card/Dto/ManifestDeckSection';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import { getCardSetsApi, CardPreview } from '@/modules/Cards/CardSet/init';
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';
import { getCardDecksApi } from '@/modules/Cards/CardDeck/init';
import CardDeckCardPreviewDialog from '@/modules/Cards/CardDeck/Component/CardDeckCardPreviewDialog.vue';

const props = withDefaults(
  defineProps<{
    modelValue: boolean;
    ruleset: string;
    mode: string;
    manifest: RuleSetManifest;
    selectedIds: number[];
    section?: ManifestDeckSection | null;
    presentDefinitionIds?: number[];
  }>(),
  { section: null, presentDefinitionIds: () => [] },
);

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  add: [card: CardDefinition, setName: string];
}>();

const open = computed({
  get: () => props.modelValue,
  set: (value: boolean) => emit('update:modelValue', value),
});
const PAGE_SIZE = 12;
const cards = ref<CardDefinition[]>([]);
const total = ref(0);
const page = ref(1);
const filters = ref<Record<string, FilterValue>>({});
const setsByName = ref<Record<number, string>>({});
const loading = ref(false);
const loadingSets = ref(false);
const error = ref<string | null>(null);
const setsError = ref<string | null>(null);
const previewOpen = ref(false);
const previewCard = ref<CardDefinition | null>(null);
let requestId = 0;
let setsRequestId = 0;

const setItems = computed(() =>
  Object.entries(setsByName.value).map(([id, name]) => ({ label: name, value: Number(id) })),
);
const filterFields = computed<FilterField[]>(() => [
  {
    key: 'setId',
    label: 'Набор',
    type: 'select',
    options: setItems.value,
  },
  {
    key: 'form',
    label: 'Форма',
    type: 'select',
    options: [
      { label: 'Типизированная', value: 'typed' },
      { label: 'Картинка', value: 'image' },
    ],
  },
]);

async function loadSets(): Promise<void> {
  const current = ++setsRequestId;
  loadingSets.value = true;
  setsError.value = null;
  try {
    const map: Record<number, string> = {};
    let offset = 0;
    let loaded = 0;
    let expected = 0;
    do {
      const response = await getCardSetsApi().findSets({
        ruleset: props.ruleset,
        limit: CardDefinitionLimits.maxPageLimit,
        offset,
      });
      expected = response.total;
      for (const set of response.items) map[set.id] = set.name;
      loaded += response.items.length;
      offset += response.items.length;
      if (response.items.length === 0) break;
    } while (loaded < expected);
    if (current !== setsRequestId) return;
    setsByName.value = map;
  } catch (caught) {
    if (current !== setsRequestId) return;
    setsError.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить наборы';
  } finally {
    if (current === setsRequestId) loadingSets.value = false;
  }
}

async function loadCards(): Promise<void> {
  const current = ++requestId;
  loading.value = true;
  error.value = null;
  try {
    const query = filters.value;
    const response = await getCardDecksApi().findCandidates({
      ruleset: props.ruleset,
      mode: props.mode,
      sectionCode: props.section?.code ?? null,
      q: typeof query.q === 'string' ? query.q : undefined,
      setId: typeof query.setId === 'number' ? query.setId : undefined,
      form: query.form === 'typed' || query.form === 'image' ? query.form : undefined,
      presentDefinitionIds: props.presentDefinitionIds,
      limit: PAGE_SIZE,
      offset: (page.value - 1) * PAGE_SIZE,
    });
    if (current !== requestId) return;
    cards.value = response.items;
    total.value = response.total;
  } catch (caught) {
    if (current !== requestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить карты';
  } finally {
    if (current === requestId) loading.value = false;
  }
}

function onFilterChange(value: Record<string, FilterValue>): void {
  filters.value = value;
  page.value = 1;
  void loadCards();
}

function onPageChange(value: number): void {
  page.value = value;
  void loadCards();
}

function isSelected(card: CardDefinition): boolean {
  return props.selectedIds.includes(card.id);
}

function setNameFor(card: CardDefinition): string {
  return setsByName.value[card.setId] ?? `Набор #${card.setId}`;
}

function openPreview(card: CardDefinition): void {
  previewCard.value = card;
  previewOpen.value = true;
}

function addCard(card: CardDefinition): void {
  if (isSelected(card)) return;
  emit('add', card, setNameFor(card));
}

watch(
  () => props.modelValue,
  (isOpen) => {
    if (!isOpen) return;
    page.value = 1;
    void loadSets();
    void loadCards();
  },
);

watch(
  () => props.presentDefinitionIds,
  () => {
    if (props.modelValue) void loadCards();
  },
  { deep: true },
);
</script>

<template>
  <SlidePanel
    v-model="open"
    width="calc(100vw - 120px)"
    max-width="1100px"
    body-flex
    :close-on-backdrop="false"
    :close-on-escape="!previewOpen"
  >
    <div class="card-deck-picker__content d-flex flex-column ga-3 pa-4 flex-grow-1">
      <FilterBar
        :fields="filterFields"
        :model-value="filters"
        settings-key="cardDeckPicker"
        placeholder="Поиск карт"
        @update:model-value="onFilterChange"
      />
      <v-alert v-if="error" type="error" density="compact">
        {{ error }}
        <template #append>
          <v-btn size="small" variant="tonal" @click="loadCards">Повторить</v-btn>
        </template>
      </v-alert>
      <v-alert v-if="setsError" type="warning" density="compact">
        {{ setsError }}
        <template #append>
          <v-btn size="small" variant="tonal" :loading="loadingSets" @click="loadSets">Повторить</v-btn>
        </template>
      </v-alert>
      <v-progress-linear v-if="loading" indeterminate />
      <div class="card-deck-picker__cards flex-grow-1">
        <div v-if="cards.length > 0" class="card-deck-picker__grid">
          <div v-for="card in cards" :key="card.id" class="card-deck-picker__card">
            <div class="card-deck-picker__card-preview" @click="openPreview(card)">
              <CardPreview :definition="card" :manifest="props.manifest" compact />
            </div>
            <v-btn
              class="card-deck-picker__add"
              :icon="isSelected(card) ? 'mdi-check' : 'mdi-plus'"
              size="x-small"
              :color="isSelected(card) ? 'success' : 'primary'"
              variant="flat"
              :title="isSelected(card) ? 'Уже в колоде' : 'Добавить в колоду'"
              :aria-label="isSelected(card) ? 'Уже в колоде' : 'Добавить в колоду'"
              @click.stop="addCard(card)"
            />
          </div>
        </div>
        <div v-else-if="!loading" class="text-center text-medium-emphasis pa-4">Активных карт не найдено</div>
      </div>
      <div v-if="total > PAGE_SIZE" class="d-flex justify-center flex-shrink-0">
        <v-pagination
          :model-value="page"
          :length="Math.ceil(total / PAGE_SIZE)"
          :total-visible="5"
          density="compact"
          @update:model-value="onPageChange"
        />
      </div>
    </div>

    <CardDeckCardPreviewDialog v-model="previewOpen" :definition="previewCard" :manifest="props.manifest" />
  </SlidePanel>
</template>

<style scoped>
.card-deck-picker__content {
  min-width: 0;
  min-height: 0;
}

.card-deck-picker__cards {
  min-height: 0;
  overflow-x: hidden;
  overflow-y: auto;
  padding: 6px 8px;
}

.card-deck-picker__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 14px 12px;
  align-items: start;
}

.card-deck-picker__card {
  position: relative;
  min-width: 0;
}

.card-deck-picker__card-preview {
  cursor: pointer;
}

.card-deck-picker__card-preview :deep(.card-preview) {
  max-width: none;
}

.card-deck-picker__card-preview :deep(.card-preview--compact .card-preview__header) {
  padding-right: 34px;
}

.card-deck-picker__add {
  position: absolute;
  top: 4px;
  right: 4px;
  z-index: 2;
  box-shadow: 0 2px 6px rgba(var(--v-theme-scrim), 0.3);
}
</style>
