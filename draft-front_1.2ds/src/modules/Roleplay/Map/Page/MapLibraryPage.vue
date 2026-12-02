<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import FolderExplorer from '@/modules/Core/UI/Component/Folder/FolderExplorer.vue';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { ExplorerLabels } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerLabels';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import { FOLDER_ICONS } from '@/modules/Core/UI/Constant/FOLDER_ICONS';
import { useMapLibrary } from '@/modules/Roleplay/Map/Composables/useMapLibrary';
import { mapFilterFields } from '@/modules/Roleplay/Map/Constant/Grid/maps/filterFields';
import { MAP_VISIBILITY_OPTIONS } from '@/modules/Roleplay/Map/Constant/Map/MAP_VISIBILITY_OPTIONS';

const route = useRoute();
const router = useRouter();
const ownerId = computed(() => Number(route.params.ownerId));
const { library, folders, maps, activeFolderCode, loading, error, counts, load, setFolder, applyFilters } =
  useMapLibrary(() => ownerId.value);
const filters = ref<Record<string, FilterValue>>({});

// Крошка папки на карте ведёт сюда с `?folder=`: сразу открываем ту же папку.
const requestedFolder = typeof route.query.folder === 'string' ? route.query.folder : '';
if (requestedFolder !== '') activeFolderCode.value = requestedFolder;

const labels: ExplorerLabels = {
  allLabel: 'Все карты',
  rootLabel: 'Без папки',
  createLabel: 'Новая папка',
  editLabel: 'Редактировать папку',
  moveLabel: 'Переместить в папку',
  deleteLabel: '',
  emptyText: 'В библиотеке пока нет карт.',
  searchEmptyText: 'Ничего не найдено',
};

const explorerFiles = computed<ExplorerFile[]>(() =>
  maps.value.map((map, index) => ({
    id: String(map.id),
    name: map.name,
    subtitle: map.description,
    folderCode: map.folderCode ?? '',
    sortOrder: index,
  })),
);
const visibilityLabel = (value: string): string =>
  MAP_VISIBILITY_OPTIONS.find((option) => option.value === value)?.title ?? value;

/** Открывает карту. */
function openFile(fileId: string): void {
  const map = maps.value.find((item) => String(item.id) === fileId);
  if (map) void router.push({ name: 'MapDetail', params: { id: map.id } });
}

/** Применяет поиск и архив. */
function onFilterChange(value: Record<string, FilterValue>): void {
  filters.value = value;
  applyFilters(typeof value.q === 'string' ? value.q.trim() : '', value.isArchived === true);
}

/** Переключает папку и держит её в адресе: ссылка на папку и «назад» работают. */
function onFolderChange(code: string | null): void {
  setFolder(code);
  const query = { ...route.query };
  if (code === null || code === '') delete query.folder;
  else query.folder = code;
  void router.replace({ name: 'MapLibrary', params: { ownerId: route.params.ownerId }, query });
}

watch(library, (value) => {
  if (value?.isOwner) void router.replace({ name: 'Maps', query: route.query });
});
onMounted(load);
</script>

<template>
  <v-container>
    <Teleport to="#editor-actions" defer>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-arrow-left" @click="router.push({ name: 'Maps' })">
        Моя библиотека
      </v-btn>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-bookshelf" @click="router.push({ name: 'MapLibraries' })">
        Все библиотеки
      </v-btn>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-refresh" :loading="loading" @click="load">Обновить</v-btn>
    </Teleport>

    <v-card>
      <v-card-text>
        <div class="mb-3">
          <div class="text-h6">{{ library?.name ?? 'Библиотека карт' }}</div>
          <div class="text-caption text-medium-emphasis">
            {{ library?.description || 'Публичная библиотека карт' }}
          </div>
        </div>

        <v-alert v-if="error" type="error" variant="tonal" class="mb-3">
          {{ error }}
          <template #append>
            <v-btn size="small" variant="tonal" @click="load">Повторить</v-btn>
          </template>
        </v-alert>

        <FilterBar
          :fields="mapFilterFields"
          :model-value="filters"
          placeholder="Поиск карт"
          @update:model-value="onFilterChange"
        />

        <FolderExplorer
          class="mt-4"
          :folders="folders"
          :files="explorerFiles"
          :counts="counts"
          :active-code="activeFolderCode"
          :can-manage="false"
          :labels="labels"
          :icons="FOLDER_ICONS"
          :can-reorder-files="false"
          @folder-change="onFolderChange"
          @open-file="openFile"
        >
          <template #file-extra="{ file }">
            <v-chip size="x-small" variant="tonal">
              {{ visibilityLabel(maps.find((map) => String(map.id) === file.id)?.visibility ?? 'public') }}
            </v-chip>
          </template>
          <template #file-actions="{ file }">
            <v-btn icon variant="text" size="x-small" title="Открыть карту" @click.stop="openFile(file.id)">
              <v-icon>mdi-open-in-new</v-icon>
            </v-btn>
          </template>
        </FolderExplorer>
      </v-card-text>
    </v-card>
  </v-container>
</template>
