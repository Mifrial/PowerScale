<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { accessService, useCurrentUser } from '@/modules/Core/User/init';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import type { CardTableSummary } from '@/modules/Cards/CardTable/Dto/CardTableSummary';
import { getCardTableApi } from '@/modules/Cards/CardTable/init';
import { getManifestLookupService } from '@/modules/Cards/CardSet/init';
import CardTableCreateDialog from '@/modules/Cards/CardTable/Component/CardTableCreateDialog.vue';
import { cardTablePresentationService } from '@/modules/Cards/CardTable/Service/Instance/cardTablePresentationService';
import { cardTableViewService } from '@/modules/Cards/CardTable/Service/Instance/cardTableViewService';

const PAGE_SIZE = 50;
const router = useRouter();
const { currentUser } = useCurrentUser();
const tables = ref<CardTableSummary[]>([]);
const total = ref(0);
const page = ref(1);
const rulesets = ref<RuleSetRecord[]>([]);
const filters = ref<Record<string, FilterValue>>({});
const loading = ref(false);
const error = ref<string | null>(null);
const createOpen = ref(false);
let requestId = 0;

const canCreate = computed(() => accessService.hasAnyPermission(currentUser.value, ['cardTable.create']));
const filterFields = computed<FilterField[]>(() => [
  {
    key: 'includeFinished',
    label: 'Завершённые',
    type: 'select',
    options: [
      { label: 'Скрыть', value: 'hide' },
      { label: 'Показать', value: 'show' },
    ],
  },
]);
const mine = computed(() => tables.value.filter((table) => table.relation !== 'open'));
const open = computed(() => tables.value.filter((table) => table.relation === 'open'));

function typeLabel(table: CardTableSummary): string {
  const record = rulesets.value.find((entry) => entry.code === table.ruleset) ?? null;

  return cardTableViewService.getTypeLabel(record, table);
}

async function loadRulesets(): Promise<void> {
  try {
    rulesets.value = await getManifestLookupService().getActiveRulesets();
  } catch {
    rulesets.value = [];
  }
}

async function load(): Promise<void> {
  const current = ++requestId;
  loading.value = true;
  error.value = null;
  try {
    const response = await getCardTableApi().findTables({
      includeFinished: filters.value.includeFinished === 'show',
      limit: PAGE_SIZE,
      offset: (page.value - 1) * PAGE_SIZE,
    });
    if (current !== requestId) return;
    tables.value = response.items;
    total.value = response.total;
  } catch (caught) {
    if (current !== requestId) return;
    error.value = caught instanceof ActionFailure ? caught.message : 'Не удалось загрузить столы';
  } finally {
    if (current === requestId) loading.value = false;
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

function openTable(table: CardTableSummary): void {
  void router.push({ name: 'CardTable', params: { tableId: table.id } });
}

function onCreated(): void {
  void load();
}

function statusColor(status: CardTableSummary['status']): string {
  if (status === 'finished') return 'grey';
  if (status === 'running') return 'success';

  return 'primary';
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
        Новый стол
      </v-btn>
    </Teleport>

    <FilterBar
      :fields="filterFields"
      :model-value="filters"
      settings-key="cardTables"
      placeholder="Поиск столов"
      @update:model-value="onFilterChange"
    />

    <v-alert v-if="error" type="error" class="mt-4">
      {{ error }}
      <template #append>
        <v-btn size="small" variant="tonal" @click="load">Повторить</v-btn>
      </template>
    </v-alert>

    <v-progress-linear v-if="loading" class="mt-4" indeterminate />

    <section class="mt-4">
      <h2 class="text-h6 mb-2">Мои столы</h2>
      <v-row>
        <v-col v-for="table in mine" :key="table.id" cols="12" sm="6" md="4">
          <v-card class="card-table-card" @click="openTable(table)">
            <v-card-title class="d-flex align-center ga-2">
              <span class="text-truncate">{{ table.name }}</span>
              <v-spacer />
              <v-chip v-if="table.hotSeat" size="x-small" color="deep-purple" variant="tonal">
                {{ cardTablePresentationService.getHotSeatLabel() }}
              </v-chip>
              <v-chip size="x-small" variant="tonal">{{ typeLabel(table) }}</v-chip>
            </v-card-title>
            <v-card-subtitle class="d-flex align-center ga-2">
              <v-chip size="x-small" :color="statusColor(table.status)">
                {{ cardTablePresentationService.getStatusLabel(table.status) }}
              </v-chip>
              <v-chip size="x-small" variant="outlined">
                {{ cardTablePresentationService.getRelationLabel(table.relation) }}
              </v-chip>
            </v-card-subtitle>
            <v-card-text> Стульев занято: {{ table.occupiedSeatCount }}/{{ table.seatCount }} </v-card-text>
          </v-card>
        </v-col>
      </v-row>
      <div v-if="mine.length === 0 && !loading" class="text-center text-medium-emphasis pa-4">Моих столов нет</div>
    </section>

    <section class="mt-6">
      <h2 class="text-h6 mb-2">Свободный вход</h2>
      <v-row>
        <v-col v-for="table in open" :key="table.id" cols="12" sm="6" md="4">
          <v-card class="card-table-card" @click="openTable(table)">
            <v-card-title class="d-flex align-center ga-2">
              <span class="text-truncate">{{ table.name }}</span>
              <v-spacer />
              <v-chip v-if="table.hotSeat" size="x-small" color="deep-purple" variant="tonal">
                {{ cardTablePresentationService.getHotSeatLabel() }}
              </v-chip>
              <v-chip size="x-small" variant="tonal">{{ typeLabel(table) }}</v-chip>
            </v-card-title>
            <v-card-subtitle>
              {{ cardTablePresentationService.getStatusLabel(table.status) }} · свободно стульев:
              {{ table.freeSeatCount }}
            </v-card-subtitle>
            <v-card-text> Занято: {{ table.occupiedSeatCount }}/{{ table.seatCount }} </v-card-text>
          </v-card>
        </v-col>
      </v-row>
      <div v-if="open.length === 0 && !loading" class="text-center text-medium-emphasis pa-4">Открытых столов нет</div>
    </section>

    <div v-if="total > PAGE_SIZE" class="d-flex justify-center mt-4">
      <v-pagination :model-value="page" :length="Math.ceil(total / PAGE_SIZE)" @update:model-value="onPageChange" />
    </div>

    <CardTableCreateDialog v-model="createOpen" :rulesets="rulesets" @created="onCreated" />
  </v-container>
</template>

<style scoped>
.card-table-card {
  cursor: pointer;
}
</style>
