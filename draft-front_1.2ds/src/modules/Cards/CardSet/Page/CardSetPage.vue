<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { accessService, useCurrentUser } from '@/modules/Core/User/init';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardSet } from '@/modules/Cards/CardSet/Dto/CardSet';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';
import { manifestLookupService } from '@/modules/Cards/CardSet/Service/Instance/manifestLookupService';
import { setCardSetTitle } from '@/modules/Cards/CardSet/init';
import CardPreview from '@/modules/Cards/CardSet/Component/CardPreview.vue';
import CardSetEditDialog from '@/modules/Cards/CardSet/Component/CardSetEditDialog.vue';

const PAGE_SIZE = 24;
const props = defineProps<{ setId: number | string }>();
const router = useRouter();
const { currentUser } = useCurrentUser();
const set = ref<CardSet | null>(null);
const manifest = ref<RuleSetManifest | null>(null);
const cards = ref<CardDefinition[]>([]);
const total = ref(0);
const page = ref(1);
const filters = ref<Record<string, FilterValue>>({});
const loadingSet = ref(false);
const loadingCards = ref(false);
const loading = computed(() => loadingSet.value || loadingCards.value);
const error = ref<string | null>(null);
const editOpen = ref(false);
let setRequestId = 0;
let cardsRequestId = 0;

const setId = computed(() => Number(props.setId));
const isOwner = computed(() => set.value !== null && currentUser.value?.id === set.value.ownerId);
const canCreate = computed(
  () => isOwner.value && accessService.hasAnyPermission(currentUser.value, ['cardSet.create']),
);
const filterFields: FilterField[] = [
  {
    key: 'form',
    label: 'Форма',
    type: 'select',
    options: [
      { label: 'Типизированная', value: 'typed' },
      { label: 'Картинка', value: 'image' },
    ],
  },
];

function ownerLabel(): string {
  if (!set.value) return '';

  return set.value.ownerId === currentUser.value?.id ? 'Мой набор' : `Владелец #${set.value.ownerId}`;
}

async function loadAll(): Promise<void> {
  const current = ++setRequestId;
  loadingSet.value = true;
  error.value = null;
  try {
    const loadedSet = await getCardSetsApi().getSet(setId.value);
    const loadedManifest = await manifestLookupService.getManifest(loadedSet.ruleset);
    if (current !== setRequestId) return;
    set.value = loadedSet;
    manifest.value = loadedManifest;
    setCardSetTitle(setId.value, loadedSet.name);
    await loadCards();
  } catch (caught) {
    if (current !== setRequestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить набор';
  } finally {
    if (current === setRequestId) loadingSet.value = false;
  }
}

async function loadCards(): Promise<void> {
  const current = ++cardsRequestId;
  loadingCards.value = true;
  error.value = null;
  try {
    const query = filters.value;
    const response = await getCardSetsApi().findCards({
      setId: setId.value,
      q: typeof query.q === 'string' ? query.q : undefined,
      form: typeof query.form === 'string' ? (query.form as 'image' | 'typed') : undefined,
      limit: PAGE_SIZE,
      offset: (page.value - 1) * PAGE_SIZE,
    });
    if (current !== cardsRequestId) return;
    cards.value = response.items;
    total.value = response.total;
  } catch (caught) {
    if (current !== cardsRequestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить карты';
  } finally {
    if (current === cardsRequestId) loadingCards.value = false;
  }
}

function retry(): void {
  if (set.value && manifest.value) {
    void loadCards();

    return;
  }
  void loadAll();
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

function openCard(card: CardDefinition): void {
  void router.push({ name: 'CardDefinition', params: { setId: setId.value, definitionId: card.id } });
}

function createCard(): void {
  void router.push({ name: 'CardDefinitionNew', params: { setId: setId.value } });
}

async function deactivateCard(card: CardDefinition): Promise<void> {
  if (!window.confirm(`Выключить карту «${card.name}»?`)) return;
  try {
    await getCardSetsApi().deactivateCard(card.id);
    await loadCards();
  } catch (caught) {
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось выключить карту';
  }
}

async function onSetChanged(): Promise<void> {
  await loadAll();
}

watch(
  () => props.setId,
  () => {
    void loadAll();
  },
);

onMounted(loadAll);
</script>

<template>
  <v-container>
    <Teleport to="#editor-actions" defer>
      <v-btn v-if="canCreate" color="primary" size="small" prepend-icon="mdi-plus" @click="createCard">
        Создать карту
      </v-btn>
    </Teleport>

    <v-alert v-if="error" type="error" class="mb-4">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="retry">Повторить</v-btn>
      </template>
    </v-alert>

    <template v-if="set && manifest">
      <div class="d-flex flex-wrap align-center ga-2 mb-3">
        <div>
          <h1 class="text-h5">{{ set.name }}</h1>
          <div class="text-caption text-medium-emphasis">{{ manifest.title }} · {{ ownerLabel() }}</div>
        </div>
        <v-spacer />
        <v-btn v-if="isOwner" variant="tonal" size="small" prepend-icon="mdi-pencil" @click="editOpen = true">
          Редактировать набор
        </v-btn>
      </div>

      <FilterBar
        :fields="filterFields"
        :model-value="filters"
        settings-key="cardSetCards"
        placeholder="Поиск карт"
        @update:model-value="onFilterChange"
      />

      <v-progress-linear v-if="loading" class="mt-4" indeterminate />

      <div v-if="cards.length > 0" class="card-set-page__grid mt-4">
        <article v-for="card in cards" :key="card.id" class="card-set-page__card" @click="openCard(card)">
          <CardPreview :definition="card" :manifest="manifest" compact />
          <div v-if="isOwner" class="card-set-page__actions">
            <v-btn
              size="small"
              variant="text"
              color="error"
              prepend-icon="mdi-eye-off-outline"
              @click.stop="deactivateCard(card)"
            >
              Выключить
            </v-btn>
          </div>
        </article>
      </div>

      <div v-if="cards.length === 0 && !loading" class="text-center text-medium-emphasis pa-8">Карт в наборе нет</div>

      <div v-if="total > PAGE_SIZE" class="d-flex justify-center mt-4">
        <v-pagination :model-value="page" :length="Math.ceil(total / PAGE_SIZE)" @update:model-value="onPageChange" />
      </div>

      <CardSetEditDialog v-model="editOpen" :set="set" @updated="onSetChanged" @deactivated="onSetChanged" />
    </template>

    <div v-else-if="loading" class="d-flex justify-center pa-8">
      <v-progress-circular indeterminate color="primary" />
    </div>
  </v-container>
</template>

<style scoped>
.card-set-page__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 220px));
  gap: 20px 16px;
  align-items: start;
  justify-content: start;
}

.card-set-page__card {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
  cursor: pointer;
  transition: transform 0.15s ease;
}

.card-set-page__card:hover {
  transform: translateY(-2px);
}

.card-set-page__card :deep(.card-preview) {
  max-width: none;
  filter: drop-shadow(0 4px 10px rgba(var(--v-theme-scrim), 0.22));
}

.card-set-page__actions {
  display: flex;
  justify-content: flex-end;
  min-height: 28px;
}
</style>
