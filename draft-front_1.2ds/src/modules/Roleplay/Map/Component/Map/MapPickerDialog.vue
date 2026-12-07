<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import type { MapFindPageQuery } from '@/modules/Roleplay/Map/Dto/MapFindPageQuery';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import { getMapApi } from '@/modules/Roleplay/Map/init';

const open = defineModel<boolean>('open', { default: false });

const props = withDefaults(
  defineProps<{
    /** Библиотека карт владельца игры; без значения — своя. */
    ownerId?: number;
    /** Уже добавленные карты: их не предлагаем. */
    excludeMapIds?: number[];
    title?: string;
  }>(),
  { ownerId: undefined, excludeMapIds: () => [], title: 'Выбрать карту' },
);

const emit = defineEmits<{
  select: [map: MapSummary];
}>();

const PAGE_SIZE = 30;

const items = ref<MapSummary[]>([]);
const total = ref(0);
const loading = ref(false);
const error = ref<string | null>(null);
const search = ref('');
let timer: ReturnType<typeof setTimeout> | null = null;
let requestId = 0;

const excluded = computed(() => new Set(props.excludeMapIds));
const canLoadMore = computed(() => items.value.length < total.value);

watch(open, (value) => {
  if (!value) return;
  search.value = '';
  items.value = [];
  total.value = 0;
  error.value = null;
  void loadPage(0);
});

watch(search, () => {
  if (!open.value) return;
  if (timer !== null) clearTimeout(timer);
  timer = setTimeout(() => {
    timer = null;
    if (!open.value) return;
    void loadPage(0);
  }, 300);
});

onBeforeUnmount(() => {
  if (timer !== null) clearTimeout(timer);
});

async function loadPage(offset: number): Promise<void> {
  const current = ++requestId;
  loading.value = true;
  error.value = null;
  try {
    const query: MapFindPageQuery = {
      limit: PAGE_SIZE,
      offset,
      isArchived: false,
    };
    if (props.ownerId !== undefined) query.ownerId = props.ownerId;
    const trimmed = search.value.trim();
    if (trimmed !== '') query.q = trimmed;
    const page = await getMapApi().findPage(query);
    if (current !== requestId) return;
    items.value = offset === 0 ? page.items : [...items.value, ...page.items];
    total.value = page.total;
  } catch (exception) {
    if (current !== requestId) return;
    error.value = exception instanceof Error ? exception.message : 'Не удалось загрузить карты';
  } finally {
    if (current === requestId) loading.value = false;
  }
}

function loadMore(): void {
  if (loading.value || !canLoadMore.value) return;
  void loadPage(items.value.length);
}

function choose(map: MapSummary): void {
  if (excluded.value.has(map.id)) return;
  emit('select', map);
  open.value = false;
}

function kindLabel(map: MapSummary): string {
  return map.kind === 'region' ? 'Регион' : 'Карта';
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable>
    <v-card>
      <v-card-title class="text-body-1 font-weight-medium">{{ props.title }}</v-card-title>
      <v-card-text>
        <v-text-field
          v-model="search"
          label="Поиск карты"
          variant="outlined"
          density="comfortable"
          prepend-inner-icon="mdi-magnify"
          clearable
          autofocus
        />

        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mt-3">
          {{ error }}
          <template #append>
            <v-btn size="small" variant="text" @click="loadPage(0)">Повторить</v-btn>
          </template>
        </v-alert>

        <v-progress-linear v-if="loading && items.length === 0" indeterminate class="mt-3" />

        <v-list v-else-if="items.length > 0" density="compact" class="mt-3">
          <v-list-item
            v-for="map in items"
            :key="map.id"
            :disabled="excluded.has(map.id)"
            @click="choose(map)"
          >
            <v-list-item-title>{{ map.name }}</v-list-item-title>
            <v-list-item-subtitle>
              {{ kindLabel(map) }}
              <span v-if="map.isArchived"> · в архиве</span>
              <span v-if="excluded.has(map.id)"> · уже в игре</span>
            </v-list-item-subtitle>
            <template #append>
              <v-icon
                :icon="map.visibility === 'public' ? 'mdi-earth' : 'mdi-lock-outline'"
                size="18"
                class="text-medium-emphasis"
              />
            </template>
          </v-list-item>
        </v-list>

        <v-alert v-else-if="!loading" type="info" variant="tonal" density="compact" class="mt-3">
          Карт не найдено.
        </v-alert>

        <div v-if="canLoadMore" class="d-flex justify-center mt-3">
          <v-btn variant="text" size="small" :loading="loading" @click="loadMore">Показать ещё</v-btn>
        </div>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">Отмена</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
