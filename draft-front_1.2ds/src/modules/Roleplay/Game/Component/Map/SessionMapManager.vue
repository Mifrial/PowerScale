<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { ExplorerLabels } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerLabels';
import type { GameFolder } from '@/modules/Roleplay/Game/Dto/Folder/GameFolder';
import type { GameWorldMap } from '@/modules/Roleplay/Game/Dto/GameWorldMap';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import GameFolderExplorer from '@/modules/Roleplay/Game/Component/Folder/GameFolderExplorer.vue';
import GameMapAddDialog from '@/modules/Roleplay/Game/Component/Map/GameMapAddDialog.vue';
import { useGameMaps } from '@/modules/Roleplay/Game/Composables/useGameMaps';

const props = defineProps<{
  open: boolean;
  gameId: number;
  ownerId: number;
  canManage: boolean;
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  view: [worldMapId: number];
  changed: [];
}>();

const gameIdRef = computed(() => props.gameId);
const {
  maps: rows,
  folders,
  canManage: canManageRows,
  loading,
  busyId,
  error,
  load,
  add,
  remove,
  setVisibility,
  setCurrent,
  saveFolders,
  moveToFolder,
} = useGameMaps(gameIdRef, false);

const query = ref('');
const activeFolderCode = ref<string | null>('');
const addOpen = ref(false);

const labels: ExplorerLabels = {
  allLabel: 'Все карты',
  rootLabel: 'Без папки',
  createLabel: 'Новая папка',
  editLabel: 'Редактировать папку',
  moveLabel: 'Переместить в папку',
  deleteLabel: '',
  emptyText: 'В игре пока нет карт.',
  searchEmptyText: 'Ничего не найдено',
};

const knownFolderCodes = computed(() => new Set(folders.value.map((folder) => folder.code)));
const filtered = computed(() => {
  const needle = query.value.trim().toLowerCase();
  if (needle === '') return rows.value;

  return rows.value.filter((row) => {
    const name = row.map?.name ?? 'карта удалена';
    const description = row.map?.description ?? '';

    return name.toLowerCase().includes(needle) || description.toLowerCase().includes(needle);
  });
});

const files = computed<ExplorerFile[]>(() =>
  filtered.value.map((row) => ({
    id: String(row.id),
    name: row.map?.name ?? 'Карта удалена',
    subtitle: rowSubtitle(row),
    folderCode: knownFolderCodes.value.has(row.folderCode) ? row.folderCode : '',
    sortOrder: row.sortOrder,
  })),
);

const counts = computed<Record<string, number>>(() => {
  const result: Record<string, number> = {};
  for (const row of filtered.value) {
    const code = knownFolderCodes.value.has(row.folderCode) ? row.folderCode : '';
    result[code] = (result[code] ?? 0) + 1;
  }

  return result;
});

const excludeMapIds = computed(() => rows.value.map((row) => row.mapId));

watch(
  () => props.open,
  (open) => {
    if (!open) return;
    query.value = '';
    activeFolderCode.value = '';
    void load();
  },
);

watch(
  () => folders.value,
  (items) => {
    const active = activeFolderCode.value;
    if (active !== null && active !== '' && !items.some((folder) => folder.code === active)) {
      activeFolderCode.value = '';
    }
  },
);

function rowOf(fileId: string): GameWorldMap | null {
  return rows.value.find((row) => row.id === Number(fileId)) ?? null;
}

function rowSubtitle(row: GameWorldMap): string {
  if (row.map === null) return `Авторская карта ${row.mapId} удалена`;
  const kind = row.map.kind === 'region' ? 'Регион' : 'Карта';

  return row.map.description || kind;
}

function visibilityLabel(row: GameWorldMap): string {
  return row.visibility === 'all' ? 'Открыта игрокам' : 'Только ведущему';
}

function onFolderChange(code: string | null): void {
  activeFolderCode.value = code;
}

function onOpenFile(fileId: string): void {
  const row = rowOf(fileId);
  if (row === null || row.isBroken) return;
  emit('view', row.id);
  emit('update:open', false);
}

async function onMove(fileId: string, folderCode: string): Promise<void> {
  const row = rowOf(fileId);
  if (row === null) return;
  if (await moveToFolder(row.id, folderCode)) emit('changed');
}

async function onSaveFolders(next: GameFolder[]): Promise<void> {
  if (await saveFolders(next)) emit('changed');
}

async function onSelectedMap(map: MapSummary): Promise<void> {
  if (await add(map.id)) {
    addOpen.value = false;
    emit('changed');
  }
}

async function onSetCurrent(row: GameWorldMap): Promise<void> {
  if (await setCurrent(row.id)) emit('changed');
}

async function onToggleVisibility(row: GameWorldMap): Promise<void> {
  if (await setVisibility(row.id, row.visibility === 'all' ? 'gm' : 'all')) emit('changed');
}

async function onRemove(row: GameWorldMap): Promise<void> {
  if (await remove(row.id)) emit('changed');
}
</script>

<template>
  <v-dialog
    :model-value="props.open"
    max-width="860"
    scrollable
    @update:model-value="emit('update:open', $event)"
  >
    <v-card>
      <v-card-title class="d-flex align-center ga-2">
        <v-icon size="20">mdi-map-legend</v-icon>
        <span>Управление картами</span>
        <v-spacer />
        <v-btn
          icon="mdi-close"
          size="small"
          variant="text"
          aria-label="Закрыть управление картами"
          @click="emit('update:open', false)"
        />
      </v-card-title>

      <v-card-text>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3">
          {{ error }}
          <template #append>
            <v-btn size="small" variant="text" @click="load">Повторить</v-btn>
          </template>
        </v-alert>

        <div class="d-flex align-center ga-2 mb-3">
          <v-text-field
            v-model="query"
            density="compact"
            variant="outlined"
            prepend-inner-icon="mdi-magnify"
            placeholder="Поиск по названию"
            hide-details
            clearable
          />
          <v-btn
            v-if="props.canManage"
            color="primary"
            variant="tonal"
            prepend-icon="mdi-plus"
            :disabled="loading"
            @click="addOpen = true"
          >
            Добавить
          </v-btn>
        </div>

        <v-progress-linear v-if="loading" indeterminate class="mb-3" />

        <div v-if="filtered.length === 0 && query.trim() !== ''" class="text-medium-emphasis text-center py-4">
          Ничего не найдено.
        </div>

        <GameFolderExplorer
          :folders="folders"
          :files="files"
          :counts="counts"
          :active-code="activeFolderCode"
          :can-manage="props.canManage && canManageRows"
          :labels="labels"
          :toolbar-inset="false"
          :can-reorder-files="false"
          @folder-change="onFolderChange"
          @move="onMove"
          @open-file="onOpenFile"
          @save-folders="onSaveFolders"
        >
          <template #file-icon>
            <v-icon size="20">mdi-map-outline</v-icon>
          </template>
          <template #file-extra="{ file }">
            <v-chip
              v-if="rowOf(file.id)?.isCurrent"
              size="x-small"
              color="primary"
              variant="tonal"
            >
              текущая
            </v-chip>
            <v-chip
              v-if="rowOf(file.id)?.visibility === 'gm'"
              size="x-small"
              color="warning"
              variant="tonal"
            >
              только ведущему
            </v-chip>
            <v-chip v-if="rowOf(file.id)?.isBroken" size="x-small" color="error" variant="tonal">
              битая
            </v-chip>
          </template>
          <template #file-actions="{ file }">
            <div class="d-flex align-center ga-1">
              <v-btn
                v-if="props.canManage && canManageRows && !rowOf(file.id)?.isBroken && !rowOf(file.id)?.isCurrent && rowOf(file.id)?.visibility === 'all'"
                icon="mdi-map-marker-check-outline"
                size="small"
                variant="text"
                :loading="busyId === Number(file.id)"
                :aria-label="`Сделать карту «${file.name}» текущей`"
                @click.stop="onSetCurrent(rowOf(file.id)!)"
              >
                <v-icon>mdi-map-marker-check-outline</v-icon>
                <v-tooltip activator="parent" location="top">Сделать текущей</v-tooltip>
              </v-btn>
              <v-btn
                v-if="!rowOf(file.id)?.isBroken"
                icon="mdi-eye-outline"
                size="small"
                variant="text"
                :aria-label="`Открыть карту «${file.name}» у себя`"
                @click.stop="onOpenFile(file.id)"
              >
                <v-icon>mdi-eye-outline</v-icon>
                <v-tooltip activator="parent" location="top">Открыть у себя</v-tooltip>
              </v-btn>
              <v-btn
                v-if="props.canManage && canManageRows && !rowOf(file.id)?.isBroken"
                :icon="rowOf(file.id)?.visibility === 'all' ? 'mdi-lock-outline' : 'mdi-lock-open-variant-outline'"
                size="small"
                variant="text"
                :loading="busyId === Number(file.id)"
                :aria-label="visibilityLabel(rowOf(file.id)!)"
                @click.stop="onToggleVisibility(rowOf(file.id)!)"
              >
                <v-icon>
                  {{ rowOf(file.id)?.visibility === 'all' ? 'mdi-lock-outline' : 'mdi-lock-open-variant-outline' }}
                </v-icon>
                <v-tooltip activator="parent" location="top">{{ visibilityLabel(rowOf(file.id)!) }}</v-tooltip>
              </v-btn>
              <v-btn
                v-if="props.canManage && canManageRows"
                icon="mdi-delete-outline"
                size="small"
                variant="text"
                color="error"
                :loading="busyId === Number(file.id)"
                :aria-label="`Убрать карту «${file.name}» из игры`"
                @click.stop="onRemove(rowOf(file.id)!)"
              >
                <v-icon>mdi-delete-outline</v-icon>
                <v-tooltip activator="parent" location="top">Убрать из игры</v-tooltip>
              </v-btn>
            </div>
          </template>
        </GameFolderExplorer>
      </v-card-text>
    </v-card>

    <GameMapAddDialog
      v-if="props.canManage"
      v-model:open="addOpen"
      :owner-id="props.ownerId"
      :exclude-map-ids="excludeMapIds"
      @select="onSelectedMap"
    />
  </v-dialog>
</template>
