<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import SlidePanel from '@/modules/Core/UI/Component/SlidePanel.vue';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';
import type { GameParticipantCandidate } from '@/modules/Roleplay/Game/Dto/GameParticipantCandidate';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import { getGameApi } from '@/modules/Roleplay/Game/init';
import { GameNpcTagFilterService } from '@/modules/Roleplay/Game/Service/GameNpcTagFilterService';
import { npcFolderTreeService } from '@/modules/Roleplay/Game/Service/Instance/npcFolderTreeService';
import { ALL_NPC_FOLDERS } from '@/modules/Roleplay/Game/Constant/NpcFolder/ALL_NPC_FOLDERS';
import { NPC_LIFE_STATUS_OPTIONS } from '@/modules/Roleplay/Game/Constant/NpcLifeStatus/NPC_LIFE_STATUS_OPTIONS';
import NpcFolderExplorer from '@/modules/Roleplay/Game/Component/Detail/NpcFolderExplorer.vue';
import NpcDetailSlider from '@/modules/Roleplay/Game/Component/Detail/NpcDetailSlider.vue';

/**
 * Слайдер выбора НПС для инициативы: тот же проводник, что на вкладке НПС,
 * но без правок — клик по строке выбирает НПС, папка открывается, лист смотрится отдельно.
 */
const open = defineModel<boolean>('open', { default: false });
const props = defineProps<{ gameId: number }>();
const emit = defineEmits<{ select: [candidates: GameParticipantCandidate[]] }>();

const tagFilter = new GameNpcTagFilterService();
const folders = ref<GameNpcFolder[]>([]);
const items = ref<GameNpcListItem[]>([]);
const facetTags = ref<GameNpcTag[]>([]);
const folderCounts = ref<Record<string, number>>({});
/** '' — корень «Без папки», null — «Все NPC»: та же навигация, что на вкладке НПС. */
const activeFolderCode = ref<string | null>('');
const filters = ref<Record<string, FilterValue>>({});
const selected = ref<GameNpcListItem[]>([]);
const nextCursor = ref<string | null>(null);
const loading = ref(false);
const loadingMore = ref(false);
const error = ref<string | null>(null);
const detailOpen = ref(false);
const detailNpcId = ref<number | null>(null);
let loadSequence = 0;
let folderSequence = 0;

const filterFields = computed<FilterField[]>(() => [
  {
    key: 'tags',
    label: 'Теги',
    type: 'npc-tags',
    options: facetTags.value.map((tag) => ({ label: tag.label, value: tag.code, color: tag.color })),
  },
  {
    key: 'folder',
    label: 'Папка',
    type: 'select',
    options: [
      { label: 'Все папки', value: ALL_NPC_FOLDERS },
      ...folders.value.map((folder) => ({
        label: npcFolderTreeService.path(folders.value, folder.code),
        value: folder.code,
      })),
    ],
  },
  {
    key: 'lifeStatus',
    label: 'Жизнь',
    type: 'select',
    options: NPC_LIFE_STATUS_OPTIONS,
  },
]);

const explorerFiles = computed<ExplorerFile[]>(() =>
  items.value
    .slice()
    .sort((left, right) => (left.sortOrder ?? 0) - (right.sortOrder ?? 0) || left.id - right.id)
    .map((npc) => ({
      id: String(npc.id),
      name: npc.name,
      folderCode: npc.folderCode ?? '',
      sortOrder: npc.sortOrder ?? 0,
    })),
);
const npcById = computed(() => new Map(items.value.map((npc) => [npc.id, npc])));
const selectedIds = computed(() => selected.value.map((npc) => String(npc.id)));
/** При поиске/тегах папки без совпадений не показываем: счётчики тогда отфильтрованы. */
const visibleFolderCodes = computed<string[] | null>(() =>
  tagFilter.hasTextOrTags(filters.value)
    ? npcFolderTreeService.withMatches(folders.value, folderCounts.value).map((folder) => folder.code)
    : null,
);

watch(
  open,
  (value) => {
    if (!value) return;
    selected.value = [];
    filters.value = {};
    activeFolderCode.value = '';
    nextCursor.value = null;
    error.value = null;
    void loadFolders();
    void load();
  },
  // Родитель рендерит слайдер через v-if: к моменту маунта open уже true.
  { immediate: true },
);

async function loadFolders(): Promise<void> {
  const sequence = ++folderSequence;
  try {
    const result = await getGameApi().getNpcFolders(props.gameId, true, countFilter());
    if (sequence !== folderSequence) return;
    folders.value = result.folders;
    const counts: Record<string, number> = {};
    for (const folder of result.folders) counts[folder.code] = folder.count ?? 0;
    folderCounts.value = counts;
    dropHiddenActiveFolder(result.folders, counts);
  } catch (caught) {
    if (sequence === folderSequence) {
      error.value = caught instanceof Error ? caught.message : 'Не удалось загрузить папки';
    }
  }
}

/** Активная папка скрыта фильтром — возвращаемся к «Все NPC» и перечитываем список. */
function dropHiddenActiveFolder(folders: GameNpcFolder[], counts: Record<string, number>): void {
  const active = activeFolderCode.value;
  if (active === null || active === '' || !tagFilter.hasTextOrTags(filters.value)) return;
  if (npcFolderTreeService.withMatches(folders, counts).some((folder) => folder.code === active)) return;
  activeFolderCode.value = null;
  void load();
}

/** Фильтр счётчиков папок: те же поиск, теги и жизнь, что у списка НПС. */
function countFilter(): { query?: string; tags?: string[]; lifeStatus?: 'alive' | 'dead' } {
  const query = filters.value.q;

  return {
    query: typeof query === 'string' ? query : undefined,
    tags: Array.isArray(filters.value.tags) ? [...filters.value.tags] : undefined,
    lifeStatus: tagFilter.lifeStatusOf(filters.value),
  };
}

async function load(append = false): Promise<void> {
  const sequence = ++loadSequence;
  if (append) loadingMore.value = true;
  else loading.value = true;
  error.value = null;
  try {
    const query = tagFilter.toListQuery(
      props.gameId,
      filters.value,
      append ? (nextCursor.value ?? undefined) : undefined,
      folders.value,
    );
    if (query.folderCodes === undefined && activeFolderCode.value !== null) {
      query.folderCodes = [activeFolderCode.value];
    }
    const result = await getGameApi().getNpcList(query);
    if (sequence !== loadSequence) return;
    items.value = append ? [...items.value, ...result.items] : result.items;
    nextCursor.value = result.nextCursor;
    facetTags.value = tagFilter.facetLabels(result.facets);
  } catch (caught) {
    if (sequence === loadSequence) error.value = caught instanceof Error ? caught.message : 'Не удалось загрузить НПС';
  } finally {
    if (sequence === loadSequence) {
      loading.value = false;
      loadingMore.value = false;
    }
  }
}

function applyFilters(model: Record<string, FilterValue>): void {
  const folderChanged = model.folder !== filters.value.folder;
  const countsChanged =
    model.q !== filters.value.q ||
    model.lifeStatus !== filters.value.lifeStatus ||
    tagFilter.tagsKey(model.tags) !== tagFilter.tagsKey(filters.value.tags);
  filters.value = model;
  if (folderChanged) activeFolderCode.value = null;
  if (countsChanged) void loadFolders();
  void load();
}

function onFilterChange(model: Record<string, FilterValue>): void {
  applyFilters(model);
}

function onFolderChange(code: string | null): void {
  activeFolderCode.value = code;
  if (filters.value.folder !== undefined && filters.value.folder !== ALL_NPC_FOLDERS) {
    filters.value = { ...filters.value, folder: ALL_NPC_FOLDERS };
  }
  void load();
}

function toggleTag(code: string): void {
  const codes = filters.value.tags;
  applyFilters({ ...filters.value, tags: tagFilter.toggle(Array.isArray(codes) ? codes : [], code) });
}

function tagsOfFile(file: ExplorerFile): GameNpcTag[] {
  return npcById.value.get(Number(file.id))?.tags ?? [];
}

function isSelected(npc: GameNpcListItem): boolean {
  return selected.value.some((item) => item.id === npc.id);
}

function toggle(npc: GameNpcListItem): void {
  selected.value = isSelected(npc) ? selected.value.filter((item) => item.id !== npc.id) : [...selected.value, npc];
}

function onFileClick(fileId: string): void {
  const npc = npcById.value.get(Number(fileId));
  if (npc) toggle(npc);
}

function clearSelection(): void {
  selected.value = [];
}

function openDetail(fileId: string): void {
  const npc = npcById.value.get(Number(fileId));
  if (!npc) return;
  detailNpcId.value = npc.id;
  detailOpen.value = true;
}

function confirm(): void {
  emit(
    'select',
    selected.value.map((npc) => ({
      entityKey: `npc:${npc.id}` as CombatEntityKey,
      kind: 'npc' as const,
      id: npc.id,
      name: npc.name,
      status: 'active' as const,
      availability: 'admissible' as const,
    })),
  );
  open.value = false;
}
</script>

<template>
  <SlidePanel
    v-model="open"
    width="calc(100vw - 120px)"
    max-width="1100px"
    body-flex
    :close-on-backdrop="false"
    :z-index="4000"
  >
    <template #header>
      <div class="d-flex align-center ga-2 px-4 py-3 flex-grow-1">
        <v-icon size="small">mdi-folder-account-outline</v-icon>
        <span class="text-subtitle-1">Выбор НПС</span>
        <v-spacer />
        <span class="text-body-2 text-medium-emphasis">Выбрано: {{ selected.length }}</span>
        <v-btn variant="text" size="small" :disabled="selected.length === 0" @click="clearSelection">
          Снять выбор
        </v-btn>
        <v-btn color="primary" variant="tonal" size="small" :disabled="selected.length === 0" @click="confirm">
          Добавить
        </v-btn>
      </div>
    </template>

    <div class="d-flex flex-column flex-grow-1 npc-select-slider">
      <div class="px-3 pt-3 pb-2">
        <FilterBar :fields="filterFields" :model-value="filters" @update:model-value="onFilterChange" />
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mt-2">{{ error }}</v-alert>
      </div>

      <div class="flex-grow-1 overflow-auto npc-select-slider__scroll">
        <div v-if="loading" class="d-flex justify-center pa-6">
          <v-progress-circular indeterminate width="2" size="28" color="primary" />
        </div>
        <template v-else>
          <NpcFolderExplorer
            :folders="folders"
            :files="explorerFiles"
            :counts="folderCounts"
            :active-code="activeFolderCode"
            :can-manage="false"
            :selected-ids="selectedIds"
            :visible-codes="visibleFolderCodes"
            @folder-change="onFolderChange"
            @open-file="onFileClick"
          >
            <template #file-icon>
              <v-avatar color="primary" size="28" variant="tonal" class="flex-shrink-0">
                <v-icon size="small">mdi-account-question</v-icon>
              </v-avatar>
            </template>
            <template #file-extra="{ file }">
              <v-chip
                v-for="tag in tagsOfFile(file)"
                :key="tag.code"
                :color="tag.color"
                size="x-small"
                variant="tonal"
                @click.stop="toggleTag(tag.code)"
              >
                {{ tag.label }}
              </v-chip>
            </template>
            <template #file-actions="{ file }">
              <v-btn icon variant="text" size="x-small" title="Открыть лист НПС" @click.stop="openDetail(file.id)">
                <v-icon>mdi-account-details</v-icon>
              </v-btn>
            </template>
          </NpcFolderExplorer>

          <div v-if="nextCursor" class="d-flex justify-center pa-3">
            <v-btn variant="text" size="small" :loading="loadingMore" @click="load(true)">Загрузить ещё</v-btn>
          </div>

          <div v-if="explorerFiles.length === 0" class="text-center text-medium-emphasis pa-6">НПС не найдены</div>
        </template>
      </div>
    </div>
  </SlidePanel>

  <NpcDetailSlider v-model:open="detailOpen" :game-id="props.gameId" :npc-id="detailNpcId" :z-index="4100" />
</template>

<style scoped>
.npc-select-slider {
  min-height: 0;
}

.npc-select-slider__scroll {
  min-height: 0;
}
</style>
