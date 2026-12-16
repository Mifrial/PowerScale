<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { accessService, useCurrentUser } from '@/modules/Core/User/init';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { CardSet } from '@/modules/Cards/CardSet/Dto/CardSet';
import { getCardSetsApi } from '@/modules/Cards/CardSet/init';
import { manifestLookupService } from '@/modules/Cards/CardSet/Service/Instance/manifestLookupService';
import CardSetCreateDialog from '@/modules/Cards/CardSet/Component/CardSetCreateDialog.vue';
import CardSetEditDialog from '@/modules/Cards/CardSet/Component/CardSetEditDialog.vue';

const PAGE_SIZE = 50;
const router = useRouter();
const { currentUser } = useCurrentUser();
const sets = ref<CardSet[]>([]);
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
const editingSet = ref<CardSet | null>(null);
let requestId = 0;

const canCreate = computed(() => accessService.hasAnyPermission(currentUser.value, ['cardSet.create']));
const filterFields = computed<FilterField[]>(() => [
  {
    key: 'ruleset',
    label: 'Система правил',
    type: 'select',
    options: rulesets.value.map((record) => ({ label: record.manifest.title, value: record.code })),
  },
]);

function ownerLabel(set: CardSet): string {
  return set.ownerId === currentUser.value?.id ? 'Мой набор' : `Владелец #${set.ownerId}`;
}

function isOwner(set: CardSet): boolean {
  return currentUser.value?.id === set.ownerId;
}

async function load(): Promise<void> {
  const current = ++requestId;
  loading.value = true;
  error.value = null;
  try {
    const query = filters.value;
    const response = await getCardSetsApi().findSets({
      q: typeof query.q === 'string' ? query.q : undefined,
      ruleset: typeof query.ruleset === 'string' ? query.ruleset : undefined,
      limit: PAGE_SIZE,
      offset: (page.value - 1) * PAGE_SIZE,
    });
    if (current !== requestId) return;
    sets.value = response.items;
    total.value = response.total;
  } catch (caught) {
    if (current !== requestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить наборы';
  } finally {
    if (current === requestId) loading.value = false;
  }
}

async function loadRulesets(): Promise<void> {
  rulesetsLoading.value = true;
  rulesetsError.value = null;
  try {
    rulesets.value = await manifestLookupService.getActiveRulesets();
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

function openSet(set: CardSet): void {
  void router.push({ name: 'CardSet', params: { setId: set.id } });
}

function openEdit(set: CardSet): void {
  editingSet.value = set;
  editOpen.value = true;
}

function onCreated(set: CardSet): void {
  void router.push({ name: 'CardSet', params: { setId: set.id } });
}

async function onSetChanged(): Promise<void> {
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
        Новый набор
      </v-btn>
    </Teleport>

    <FilterBar
      :fields="filterFields"
      :model-value="filters"
      settings-key="cardSets"
      placeholder="Поиск наборов"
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
      <v-col v-for="set in sets" :key="set.id" cols="12" sm="6" md="4">
        <v-card class="card-set-card" @click="openSet(set)">
          <v-card-title class="d-flex align-center ga-2">
            <span class="text-truncate">{{ set.name }}</span>
            <v-spacer />
            <v-chip size="x-small" variant="tonal">{{ set.ruleset }}</v-chip>
          </v-card-title>
          <v-card-subtitle>{{ ownerLabel(set) }}</v-card-subtitle>
          <v-card-actions>
            <v-chip v-if="set.ownerId === currentUser?.id" size="x-small" color="primary" variant="tonal"> мой </v-chip>
            <v-spacer />
            <v-btn
              v-if="isOwner(set)"
              icon="mdi-pencil-outline"
              size="small"
              variant="text"
              title="Переименовать или выключить"
              @click.stop="openEdit(set)"
            />
          </v-card-actions>
        </v-card>
      </v-col>
    </v-row>

    <div v-if="sets.length === 0 && !loading" class="text-center text-medium-emphasis pa-8">Наборы карт не найдены</div>

    <div v-if="total > PAGE_SIZE" class="d-flex justify-center mt-4">
      <v-pagination :model-value="page" :length="Math.ceil(total / PAGE_SIZE)" @update:model-value="onPageChange" />
    </div>

    <CardSetCreateDialog v-model="createOpen" :rulesets="rulesets" @created="onCreated" />
    <CardSetEditDialog v-model="editOpen" :set="editingSet" @updated="onSetChanged" @deactivated="onSetChanged" />
  </v-container>
</template>

<style scoped>
.card-set-card {
  cursor: pointer;
}
</style>
