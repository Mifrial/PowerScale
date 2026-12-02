<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { ExplorerLabels } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerLabels';
import type { Folder } from '@/modules/Core/UI/Dto/Folder/Folder';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import FolderExplorer from '@/modules/Core/UI/Component/Folder/FolderExplorer.vue';
import { FOLDER_ICONS } from '@/modules/Core/UI/Constant/FOLDER_ICONS';
import { accessService, useCurrentUser } from '@/modules/Core/User/init';
import MapCreateDialog from '@/modules/Roleplay/Map/Component/Map/MapCreateDialog.vue';
import MapLibrarySettingsDialog from '@/modules/Roleplay/Map/Component/Map/MapLibrarySettingsDialog.vue';
import MapMoveToFolderDialog from '@/modules/Roleplay/Map/Component/Map/MapMoveToFolderDialog.vue';
import { useMapLibrary } from '@/modules/Roleplay/Map/Composables/useMapLibrary';
import { mapFilterFields } from '@/modules/Roleplay/Map/Constant/Grid/maps/filterFields';
import { MAP_VISIBILITY_OPTIONS } from '@/modules/Roleplay/Map/Constant/Map/MAP_VISIBILITY_OPTIONS';
import type { MapFolder } from '@/modules/Roleplay/Map/Dto/MapFolder';
import type { MapMeta } from '@/modules/Roleplay/Map/Dto/MapMeta';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import type { SaveMapLibraryData } from '@/modules/Roleplay/Map/Dto/SaveMapLibraryData';
import { MapApiError } from '@/modules/Roleplay/Map/Service/MapApiError';

const router = useRouter();
const route = useRoute();
const { currentUser } = useCurrentUser();
const {
  library,
  folders,
  maps,
  activeFolderCode,
  loading,
  error,
  canEdit,
  counts,
  load,
  setFolder,
  applyFilters,
  createMap,
  archiveMap,
  moveMap,
  saveFolders,
  saveLibrary,
} = useMapLibrary();

const canCreate = computed(() => accessService.hasAnyPermission(currentUser.value, ['map.edit']));
const filters = ref<Record<string, FilterValue>>({});
const createOpen = ref(false);
const creating = ref(false);
const createError = ref<string | null>(null);
const archiveTarget = ref<MapSummary | null>(null);
const moveTarget = ref<MapSummary | null>(null);
const settingsOpen = ref(false);
const settingsSaving = ref(false);
const settingsError = ref<string | null>(null);
const actionError = ref<string | null>(null);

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
const isPrivateLibrary = computed(() => library.value?.visibility === 'private');

/** Карта строки проводника. */
function mapOfFile(fileId: string): MapSummary | null {
  return maps.value.find((map) => String(map.id) === fileId) ?? null;
}

/** Открывает карту. */
function openMap(map: MapSummary): void {
  void router.push({ name: 'MapDetail', params: { id: map.id } });
}

/** Открывает карту по id строки. */
function openFile(fileId: string): void {
  const map = mapOfFile(fileId);
  if (map) openMap(map);
}

/** Переносит карту из проводника. */
function onMove(fileId: string, folderCode: string): void {
  const map = mapOfFile(fileId);
  if (map) void runAction(() => moveMap(map.id, folderCode));
}

/** Открывает диалог переноса карты. */
function requestMove(fileId: string): void {
  moveTarget.value = mapOfFile(fileId);
}

/** Архивирует карту из проводника. */
function requestArchive(fileId: string): void {
  archiveTarget.value = mapOfFile(fileId);
}

/** Сохраняет дерево папок из проводника. */
function onSaveFolders(nextFolders: Folder[]): void {
  const mapped: MapFolder[] = nextFolders.map((folder) => ({
    ...folder,
    visibility: folder.visibility ?? 'public',
  }));
  void runAction(() => saveFolders(mapped));
}

/** Применяет фильтры поиска и архива. */
function onFilterChange(value: Record<string, FilterValue>): void {
  filters.value = value;
  const query = typeof value.q === 'string' ? value.q.trim() : '';
  const archived = value.isArchived === true;
  applyFilters(query, archived);
}

/** Переключает папку и держит её в адресе: ссылка на папку и «назад» работают. */
function onFolderChange(code: string | null): void {
  setFolder(code);
  const query = { ...route.query };
  if (code === null || code === '') delete query.folder;
  else query.folder = code;
  void router.replace({ name: 'Maps', query });
}

/** Создаёт карту в активной папке. */
async function submitCreate(meta: MapMeta): Promise<void> {
  creating.value = true;
  createError.value = null;
  try {
    const created = await createMap(meta);
    createOpen.value = false;
    openMap(created);
  } catch (caught) {
    createError.value = caught instanceof MapApiError ? caught.message : 'Не удалось создать карту';
  } finally {
    creating.value = false;
  }
}

/** Архивирует выбранную карту. */
function archiveSelected(): void {
  const target = archiveTarget.value;
  if (!target) return;
  archiveTarget.value = null;
  void runAction(() => archiveMap(target.id));
}

/** Переносит выбранную карту в папку. */
function moveSelected(code: string): void {
  const target = moveTarget.value;
  if (!target) return;
  moveTarget.value = null;
  void runAction(() => moveMap(target.id, code));
}

/** Сохраняет настройки библиотеки. */
async function submitSettings(data: SaveMapLibraryData): Promise<void> {
  settingsSaving.value = true;
  settingsError.value = null;
  try {
    await saveLibrary(data);
    settingsOpen.value = false;
  } catch (caught) {
    settingsError.value = caught instanceof MapApiError ? caught.message : 'Не удалось сохранить библиотеку';
  } finally {
    settingsSaving.value = false;
  }
}

/** Выполняет действие и показывает ошибку. */
async function runAction(action: () => Promise<void>): Promise<void> {
  actionError.value = null;
  try {
    await action();
  } catch (caught) {
    actionError.value = caught instanceof MapApiError ? caught.message : 'Не удалось выполнить действие';
  }
}

onMounted(load);
</script>

<template>
  <v-container>
    <Teleport to="#editor-actions" defer>
      <v-btn v-if="canEdit" variant="tonal" size="small" prepend-icon="mdi-cog-outline" @click="settingsOpen = true">
        Библиотека
      </v-btn>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-bookshelf" @click="router.push({ name: 'MapLibraries' })">
        Все библиотеки
      </v-btn>
      <v-btn v-if="canCreate" color="primary" size="small" prepend-icon="mdi-plus" @click="createOpen = true">
        Новая карта
      </v-btn>
      <v-btn variant="tonal" size="small" prepend-icon="mdi-refresh" :loading="loading" @click="load">Обновить</v-btn>
    </Teleport>

    <Teleport to="#editor-mode" defer>
      <v-chip
        v-if="library"
        size="small"
        :color="isPrivateLibrary ? 'warning' : 'success'"
        :prepend-icon="isPrivateLibrary ? 'mdi-lock-outline' : 'mdi-earth'"
        variant="tonal"
      >
        {{ isPrivateLibrary ? 'Доступ закрыт' : 'Открыт публичный доступ' }}
      </v-chip>
    </Teleport>

    <v-card>
      <v-card-text>
        <v-alert v-if="isPrivateLibrary" type="info" variant="tonal" density="compact" class="mb-3">
          Библиотека приватная: другие не видят ни её, ни папки, даже если карта публичная.
          <template #append>
            <v-btn v-if="canEdit" size="small" variant="text" @click="settingsOpen = true">Изменить</v-btn>
          </template>
        </v-alert>

        <FilterBar
          :fields="mapFilterFields"
          :model-value="filters"
          placeholder="Поиск карт"
          @update:model-value="onFilterChange"
        />

        <v-alert v-if="error" type="error" variant="tonal" class="mt-4">
          {{ error }}
          <template #append>
            <v-btn size="small" variant="tonal" @click="load">Повторить</v-btn>
          </template>
        </v-alert>
        <v-alert v-if="actionError" type="error" variant="tonal" density="compact" class="mt-4">
          {{ actionError }}
        </v-alert>

        <FolderExplorer
          class="mt-4"
          :folders="folders"
          :files="explorerFiles"
          :counts="counts"
          :active-code="activeFolderCode"
          :can-manage="canEdit"
          :labels="labels"
          :icons="FOLDER_ICONS"
          :show-folder-visibility="true"
          :can-reorder-files="false"
          @folder-change="onFolderChange"
          @move="onMove"
          @open-file="openFile"
          @request-move-file="requestMove"
          @save-folders="onSaveFolders"
        >
          <template #file-extra="{ file }">
            <v-chip size="x-small" variant="tonal">
              {{ visibilityLabel(maps.find((map) => String(map.id) === file.id)?.visibility ?? 'private') }}
            </v-chip>
          </template>
          <template #file-actions="{ file }">
            <v-btn icon variant="text" size="x-small" title="Открыть карту" @click.stop="openFile(file.id)">
              <v-icon>mdi-open-in-new</v-icon>
            </v-btn>
            <v-btn
              v-if="canEdit"
              icon
              variant="text"
              size="x-small"
              title="Переместить в папку"
              @click.stop="requestMove(file.id)"
            >
              <v-icon>mdi-folder-move-outline</v-icon>
            </v-btn>
            <v-btn
              v-if="canEdit"
              icon
              variant="text"
              size="x-small"
              title="В архив"
              @click.stop="requestArchive(file.id)"
            >
              <v-icon>mdi-archive-arrow-down-outline</v-icon>
            </v-btn>
          </template>
        </FolderExplorer>
      </v-card-text>
    </v-card>

    <MapCreateDialog v-model:open="createOpen" :submitting="creating" @submit="submitCreate" />
    <v-alert v-if="createError" type="error" variant="tonal" density="compact" class="mt-2">
      {{ createError }}
    </v-alert>

    <MapMoveToFolderDialog
      :open="moveTarget !== null"
      :map-name="moveTarget?.name ?? ''"
      :current-code="moveTarget?.folderCode ?? ''"
      :folders="folders"
      @update:open="moveTarget = null"
      @move="moveSelected"
    />

    <MapLibrarySettingsDialog
      v-model:open="settingsOpen"
      :library="library"
      :saving="settingsSaving"
      :error="settingsError"
      @save="submitSettings"
    />

    <v-dialog :model-value="archiveTarget !== null" max-width="420" @update:model-value="archiveTarget = null">
      <v-card>
        <v-card-title class="text-body-1 font-weight-medium">В архив</v-card-title>
        <v-card-text>Карта «{{ archiveTarget?.name }}» станет недоступна в общем списке.</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="archiveTarget = null">Отмена</v-btn>
          <v-btn color="error" variant="tonal" @click="archiveSelected">В архив</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>
