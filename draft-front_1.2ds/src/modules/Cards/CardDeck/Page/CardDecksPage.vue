<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { accessService, useCurrentUser } from '@/modules/Core/User/init';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import { getCardDecksApi } from '@/modules/Cards/CardDeck/init';
import { getManifestLookupService } from '@/modules/Cards/CardSet/init';
import CardDeckCreateDialog from '@/modules/Cards/CardDeck/Component/CardDeckCreateDialog.vue';
import CardDeckEditDialog from '@/modules/Cards/CardDeck/Component/CardDeckEditDialog.vue';
import { cardDeckViewService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckViewService';

const PAGE_SIZE = 50;
const router = useRouter();
const { currentUser } = useCurrentUser();
const decks = ref<CardDeck[]>([]);
const total = ref(0);
const page = ref(1);
const rulesets = ref<RuleSetRecord[]>([]);
const filters = ref<Record<string, FilterValue>>({});
const loading = ref(false);
const error = ref<string | null>(null);
const rulesetsLoading = ref(false);
const rulesetsError = ref<string | null>(null);
const createOpen = ref(false);
const editOpen = ref(false);
const editingDeck = ref<CardDeck | null>(null);
let requestId = 0;

const canCreate = computed(() => accessService.hasAnyPermission(currentUser.value, ['cardDeck.create']));
const rulesetMap = computed(() => new Map(rulesets.value.map((record) => [record.code, record])));
const filterFields = computed<FilterField[]>(() => {
  const fields: FilterField[] = [
    {
      key: 'ruleset',
      label: 'Система правил',
      type: 'select',
      options: rulesets.value.map((record) => ({ label: record.manifest.title, value: record.code })),
    },
  ];
  const selectedRuleset =
    typeof filters.value.ruleset === 'string'
      ? rulesets.value.find((record) => record.code === filters.value.ruleset)
      : undefined;
  const modeOptions = new Map<string, string>();
  for (const record of selectedRuleset ? [selectedRuleset] : rulesets.value) {
    for (const mode of record.manifest.modes) {
      if (modeOptions.has(mode.code)) continue;
      modeOptions.set(mode.code, selectedRuleset ? mode.title : `${record.manifest.title}: ${mode.title}`);
    }
  }
  fields.push({
    key: 'mode',
    label: 'Режим',
    type: 'select',
    options: [...modeOptions.entries()].map(([value, label]) => ({ label, value })),
  });
  if (currentUser.value) {
    fields.push({
      key: 'ownerId',
      label: 'Владелец',
      type: 'select',
      options: [
        { label: 'Все колоды', value: 'all' },
        { label: 'Мои колоды', value: 'mine' },
      ],
    });
  }

  return fields;
});

function typeLabel(deck: CardDeck): string {
  return cardDeckViewService.getTypeLabel(rulesetMap.value.get(deck.ruleset) ?? null, deck);
}

function ownerLabel(deck: CardDeck): string {
  return cardDeckViewService.getOwnerLabel(deck, currentUser.value?.id);
}

function isOwner(deck: CardDeck): boolean {
  return currentUser.value?.id === deck.ownerId;
}

async function load(): Promise<void> {
  const current = ++requestId;
  loading.value = true;
  error.value = null;
  try {
    const query = filters.value;
    const ownerId = query.ownerId === 'mine' && currentUser.value ? currentUser.value.id : undefined;
    const response = await getCardDecksApi().findDecks({
      q: typeof query.q === 'string' ? query.q : undefined,
      ruleset: typeof query.ruleset === 'string' ? query.ruleset : undefined,
      mode: typeof query.mode === 'string' ? query.mode : undefined,
      ownerId,
      limit: PAGE_SIZE,
      offset: (page.value - 1) * PAGE_SIZE,
    });
    if (current !== requestId) return;
    decks.value = response.items;
    total.value = response.total;
  } catch (caught) {
    if (current !== requestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить колоды';
  } finally {
    if (current === requestId) loading.value = false;
  }
}

async function loadRulesets(): Promise<void> {
  rulesetsLoading.value = true;
  rulesetsError.value = null;
  try {
    rulesets.value = await getManifestLookupService().getActiveRulesets();
  } catch (caught) {
    rulesets.value = [];
    rulesetsError.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить системы правил';
  } finally {
    rulesetsLoading.value = false;
  }
}

function onFilterChange(value: Record<string, FilterValue>): void {
  filters.value = value;
  page.value = 1;
  void load();
}

function onPageChange(value: number): void {
  page.value = value;
  void load();
}

function openDeck(deck: CardDeck): void {
  void router.push({ name: 'CardDeck', params: { deckId: deck.id } });
}

function openEdit(deck: CardDeck): void {
  editingDeck.value = deck;
  editOpen.value = true;
}

function onCreated(deck: CardDeck): void {
  void router.push({ name: 'CardDeck', params: { deckId: deck.id } });
}

async function onDeckChanged(): Promise<void> {
  await load();
}

onMounted(() => {
  void loadRulesets();
  void load();
});
</script>

<template>
  <v-container>
    <Teleport to="#editor-actions" defer>
      <v-btn v-if="canCreate" color="primary" size="small" prepend-icon="mdi-plus" @click="createOpen = true">
        Новая дека
      </v-btn>
    </Teleport>

    <FilterBar
      :fields="filterFields"
      :model-value="filters"
      settings-key="cardDecks"
      placeholder="Поиск колод"
      @update:model-value="onFilterChange"
    />

    <v-alert v-if="error" type="error" class="mt-4">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="load">Повторить</v-btn>
      </template>
    </v-alert>

    <v-alert v-if="rulesetsError" type="warning" class="mt-4">
      {{ rulesetsError }}
      <template #append>
        <v-btn size="small" variant="tonal" :loading="rulesetsLoading" @click="loadRulesets">Повторить</v-btn>
      </template>
    </v-alert>

    <v-progress-linear v-if="loading" class="mt-4" indeterminate />

    <v-row class="mt-4">
      <v-col v-for="deck in decks" :key="deck.id" cols="12" sm="6" md="4">
        <v-card class="card-deck-card" @click="openDeck(deck)">
          <v-card-title class="d-flex align-center ga-2">
            <span class="text-truncate">{{ deck.name }}</span>
            <v-spacer />
            <v-chip size="x-small" variant="tonal">{{ typeLabel(deck) }}</v-chip>
          </v-card-title>
          <v-card-subtitle>{{ ownerLabel(deck) }}</v-card-subtitle>
          <v-card-actions>
            <v-chip v-if="isOwner(deck)" size="x-small" color="primary" variant="tonal">моя</v-chip>
            <v-spacer />
            <v-btn
              v-if="isOwner(deck)"
              icon="mdi-pencil-outline"
              size="small"
              variant="text"
              title="Переименовать или выключить"
              @click.stop="openEdit(deck)"
            />
          </v-card-actions>
        </v-card>
      </v-col>
    </v-row>

    <div v-if="decks.length === 0 && !loading" class="text-center text-medium-emphasis pa-8">Колоды не найдены</div>

    <div v-if="total > PAGE_SIZE" class="d-flex justify-center mt-4">
      <v-pagination :model-value="page" :length="Math.ceil(total / PAGE_SIZE)" @update:model-value="onPageChange" />
    </div>

    <CardDeckCreateDialog v-model="createOpen" :rulesets="rulesets" @created="onCreated" />
    <CardDeckEditDialog v-model="editOpen" :deck="editingDeck" @updated="onDeckChanged" @deactivated="onDeckChanged" />
  </v-container>
</template>

<style scoped>
.card-deck-card {
  cursor: pointer;
}
</style>
