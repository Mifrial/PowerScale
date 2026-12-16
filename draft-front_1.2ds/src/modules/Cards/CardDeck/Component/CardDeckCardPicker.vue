<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import { CardPreview, getCardSetsApi } from '@/modules/Cards/CardSet/init';
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';

const props = defineProps<{
  modelValue: boolean;
  ruleset: string;
  manifest: RuleSetManifest;
  selectedIds: number[];
}>();

const emit = defineEmits<{
  'update:modelValue': [value: boolean];
  add: [card: CardDefinition, setName: string];
}>();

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
    const response = await getCardSetsApi().findCards({
      ruleset: props.ruleset,
      q: typeof query.q === 'string' ? query.q : undefined,
      setId: typeof query.setId === 'number' ? query.setId : undefined,
      form: query.form === 'typed' || query.form === 'image' ? query.form : undefined,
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

function close(): void {
  emit('update:modelValue', false);
}

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return;
    page.value = 1;
    void loadSets();
    void loadCards();
  },
);
</script>

<template>
  <v-dialog :model-value="props.modelValue" max-width="960" @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title>Добавить карты в колоду</v-card-title>
      <v-card-text class="d-flex flex-column ga-3">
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
        <v-row>
          <v-col v-for="card in cards" :key="card.id" cols="12" sm="6" md="4">
            <div class="d-flex flex-column ga-2">
              <CardPreview :definition="card" :manifest="props.manifest" compact />
              <div class="text-caption text-medium-emphasis">{{ setNameFor(card) }}</div>
              <v-btn
                size="small"
                :color="isSelected(card) ? undefined : 'primary'"
                :variant="isSelected(card) ? 'tonal' : 'flat'"
                :disabled="isSelected(card)"
                prepend-icon="mdi-plus"
                @click="emit('add', card, setNameFor(card))"
              >
                {{ isSelected(card) ? 'Уже в колоде' : 'Добавить' }}
              </v-btn>
            </div>
          </v-col>
        </v-row>
        <div v-if="cards.length === 0 && !loading" class="text-center text-medium-emphasis pa-4">
          Активных карт не найдено
        </div>
        <div v-if="total > PAGE_SIZE" class="d-flex justify-center">
          <v-pagination :model-value="page" :length="Math.ceil(total / PAGE_SIZE)" @update:model-value="onPageChange" />
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="close">Закрыть</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
