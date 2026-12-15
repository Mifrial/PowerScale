<script setup lang="ts">
import { computed, defineAsyncComponent, onUnmounted, ref, watch } from 'vue';
import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';
import type { FilterValue } from '@/modules/Core/UI/Dto/Filter/Values/FilterValue';
import FilterBar from '@/modules/Core/UI/Component/FilterBar.vue';
import type { ExplorerFile } from '@/modules/Core/UI/Dto/FileExplorer/ExplorerFile';
import { useCurrentUser } from '@/modules/Core/User/init';
import { getGameApi, getGameRealtimePort } from '@/modules/Roleplay/Game/init';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';
import NpcFolderExplorer from '@/modules/Roleplay/Game/Component/Detail/NpcFolderExplorer.vue';
import { npcFolderTreeService } from '@/modules/Roleplay/Game/Service/Instance/npcFolderTreeService';
import { ALL_NPC_FOLDERS } from '@/modules/Roleplay/Game/Constant/NpcFolder/ALL_NPC_FOLDERS';
import { NPC_LIFE_STATUS_OPTIONS } from '@/modules/Roleplay/Game/Constant/NpcLifeStatus/NPC_LIFE_STATUS_OPTIONS';
import { GameNpcTagFilterService } from '@/modules/Roleplay/Game/Service/GameNpcTagFilterService';
import type { SheetVisibility } from '@/modules/Roleplay/Character/Dto/SheetVisibility';
import type { GameMember } from '@/modules/Roleplay/Game/Dto/GameMember';
import NpcCard, { type NpcCardData } from '@/modules/Roleplay/Game/Component/Detail/NpcCard.vue';
import SheetVisibilityDialog from '@/modules/Roleplay/Game/Component/Detail/SheetVisibilityDialog.vue';
import NpcMigrationDialog from '@/modules/Roleplay/Game/Component/Detail/NpcMigrationDialog.vue';
import NpcMassMigrationDialog from '@/modules/Roleplay/Game/Component/Detail/NpcMassMigrationDialog.vue';
import NpcDetailSlider from '@/modules/Roleplay/Game/Component/Detail/NpcDetailSlider.vue';
import NpcTagColorsDialog from '@/modules/Roleplay/Game/Component/Detail/NpcTagColorsDialog.vue';
import { needsNpcMigration } from '@/modules/Roleplay/Game/Utils/npcRevision';
import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';
import type { SpawnBestiaryResult } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryResult';
import type { BestiaryPackPickerSource } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPickerSource';
import { bestiaryPickerSources } from '@/modules/Roleplay/Game/Utils/bestiaryPickerSources';

/** Динамический импорт: Game не может статически импортировать Component бестиария. */
const BestiaryPicker = defineAsyncComponent(() => import('@/modules/Roleplay/Bestiary/Component/BestiaryPicker.vue'));
import type { GameRealtimeEvent } from '@/modules/Roleplay/Game/Dto/GameRealtimeEvent';

const props = defineProps<{
  /** Активна ли вкладка: перезагрузка при активации (v-window не размонтирует вкладки). */
  active: boolean;
  gameId: number;
  canManage: boolean;
  isMember: boolean;
  members: GameMember[];
  spaceId: number | null;
  spaceCode: string | null;
  rulesRevision: number | null;
}>();

const { currentUser } = useCurrentUser();

const tagFilter = new GameNpcTagFilterService();
const npcs = ref<GameNpcListItem[]>([]);
const sortedNpcs = computed(() =>
  npcs.value.slice().sort((left, right) => (left.sortOrder ?? 0) - (right.sortOrder ?? 0) || left.id - right.id),
);
const npcById = computed(() => new Map(sortedNpcs.value.map((npc) => [npc.id, npc])));
/** В conduct-е каждая строка — реальный NPC: свёрнутые пачки нельзя переставлять. */
const explorerFiles = computed<ExplorerFile[]>(() => sortedNpcs.value.map(toExplorerFile));
const pickerOpen = ref(false);
const pickerSources = ref<BestiaryPackPickerSource[]>([]);

async function loadPacks(): Promise<void> {
  try {
    pickerSources.value = bestiaryPickerSources(await getGameApi().getBestiaryPacks(props.gameId));
  } catch {
    pickerSources.value = [];
  }
}

async function openPicker(): Promise<void> {
  await loadPacks();
  pickerOpen.value = true;
}

async function spawnFromBestiary(data: SpawnBestiaryData): Promise<SpawnBestiaryResult> {
  return getGameApi().spawnBestiary(props.gameId, data);
}

async function onCreaturesSpawned(): Promise<void> {
  pickerOpen.value = false;
  await loadFolders();
  await load();
}
const facetTags = ref<GameNpcTag[]>([]);
const npcFolders = ref<GameNpcFolder[]>([]);
const folderCounts = ref<Record<string, number>>({});
/** '' — корень «Без папки» (по умолчанию), null — «Все NPC». */
const activeFolderCode = ref<string | null>('');
const moveDialogOpen = ref(false);
const moveNpcId = ref<number | null>(null);
const moveFolderCode = ref('');
/** Модель FilterBar — единственный источник фильтра списка. */
const filters = ref<Record<string, FilterValue>>({});
/** При поиске/тегах папки без совпадений не показываем: счётчики тогда отфильтрованы. */
const visibleFolderCodes = computed<string[] | null>(() =>
  tagFilter.hasTextOrTags(filters.value)
    ? npcFolderTreeService.withMatches(npcFolders.value, folderCounts.value).map((folder) => folder.code)
    : null,
);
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
      ...npcFolders.value.map((folder) => ({
        label: npcFolderTreeService.path(npcFolders.value, folder.code),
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
const colorsDialogOpen = ref(false);
const nextCursor = ref<string | null>(null);
const loading = ref(false);
const loadingMore = ref(false);
const error = ref<string | null>(null);
const actionError = ref<string | null>(null);
let loadSequence = 0;
let folderSequence = 0;
let realtimeRequestSequence = 0;
let stopRealtimeSubscription: (() => void) | null = null;
let realtimeCursor = 0;
let realtimeApplyChain = Promise.resolve();

const adding = ref(false);
const newName = ref('');
const creating = ref(false);
const proposing = ref(false);
const proposalName = ref('');
const proposalDescription = ref('');

const cardOpen = ref(false);
const selectedNpc = ref<GameNpc | null>(null);

const npcSliderOpen = ref(false);
const sliderNpcId = ref<number | null>(null);

const visibilityOpen = ref(false);
const visibilityTarget = ref<GameNpc | null>(null);

const migrationOpen = ref(false);
const migrationTarget = ref<GameNpc | null>(null);
const massMigrationOpen = ref(false);

function toExplorerFile(npc: GameNpcListItem): ExplorerFile {
  return { id: String(npc.id), name: npc.name, folderCode: npc.folderCode ?? '', sortOrder: npc.sortOrder ?? 0 };
}

function npcOfFile(file: ExplorerFile): GameNpcListItem | null {
  return npcById.value.get(Number(file.id)) ?? null;
}

function tagsOfFile(file: ExplorerFile): GameNpcTag[] {
  return npcOfFile(file)?.tags ?? [];
}

function needsMigrationOfFile(file: ExplorerFile): boolean {
  const npc = npcOfFile(file);

  return npc !== null && npcListItemNeedsMigration(npc);
}

function toggleTag(code: string): void {
  const selected = filters.value.tags;
  applyFilters({ ...filters.value, tags: tagFilter.toggle(Array.isArray(selected) ? selected : [], code) });
}

function applyFilters(model: Record<string, FilterValue>): void {
  const folderChanged = model.folder !== filters.value.folder;
  const countsChanged =
    model.q !== filters.value.q ||
    model.lifeStatus !== filters.value.lifeStatus ||
    tagFilter.tagsKey(model.tags) !== tagFilter.tagsKey(filters.value.tags);
  filters.value = model;
  if (folderChanged) activeFolderCode.value = null;
  if (!props.active) return;
  if (countsChanged) void loadFolders();
  void load();
}

function onFilterChange(model: Record<string, FilterValue>): void {
  applyFilters(model);
}

async function loadFolders(): Promise<void> {
  const sequence = ++folderSequence;
  try {
    const result = await getGameApi().getNpcFolders(props.gameId, true, countFilter());
    if (sequence !== folderSequence) return;
    npcFolders.value = result.folders;
    const counts: Record<string, number> = {};
    for (const folder of result.folders) counts[folder.code] = folder.count ?? 0;
    folderCounts.value = counts;
    if (activeFolderCode.value !== null && activeFolderCode.value !== '') {
      if (!result.folders.some((folder) => folder.code === activeFolderCode.value)) activeFolderCode.value = null;
    }
    dropHiddenActiveFolder(result.folders, counts);
  } catch (e) {
    if (sequence === folderSequence) {
      actionError.value = e instanceof Error ? e.message : 'Не удалось загрузить папки';
    }
  }
}

/** Активная папка скрыта фильтром — возвращаемся к «Все NPC» и перечитываем список. */
function dropHiddenActiveFolder(folders: GameNpcFolder[], counts: Record<string, number>): void {
  const active = activeFolderCode.value;
  if (active === null || active === '' || !tagFilter.hasTextOrTags(filters.value)) return;
  if (npcFolderTreeService.withMatches(folders, counts).some((folder) => folder.code === active)) return;
  activeFolderCode.value = null;
  if (props.active) void load();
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

function onFolderChange(code: string | null): void {
  activeFolderCode.value = code;
  if (filters.value.folder !== undefined && filters.value.folder !== ALL_NPC_FOLDERS) {
    filters.value = { ...filters.value, folder: ALL_NPC_FOLDERS };
  }
  if (props.active) void load();
}

async function saveFolders(folders: GameNpcFolder[]): Promise<void> {
  await run(async () => {
    await getGameApi().saveNpcFolders(props.gameId, folders);
    await loadFolders();
    await load();
  });
}

async function moveNpc(npcId: number, folderCode: string): Promise<void> {
  await run(async () => {
    const npc = npcs.value.find((row) => row.id === npcId);
    await getGameApi().moveNpcToFolder(props.gameId, {
      npcId,
      folderCode,
      expectedNpcActualVersion: npc?.actualVersion ?? 1,
    });
    moveDialogOpen.value = false;
    await loadFolders();
    await load();
  });
}

function onExplorerOpen(fileId: string): void {
  const npc = npcById.value.get(Number(fileId));
  if (npc) void openCard(npc);
}

function onExplorerRequestMove(fileId: string): void {
  const npc = npcById.value.get(Number(fileId));
  if (!npc) return;
  moveNpcId.value = npc.id;
  moveFolderCode.value = npc.folderCode ?? '';
  moveDialogOpen.value = true;
}

async function onExplorerReorder(
  sourceNpcId: number,
  targetNpcId: number,
  placement: 'before' | 'after',
): Promise<void> {
  const source = npcById.value.get(sourceNpcId);
  const target = npcById.value.get(targetNpcId);
  if (!source || !target || (source.folderCode ?? '') !== (target.folderCode ?? '')) return;
  await run(async () => {
    const result = await getGameApi().reorderNpc(props.gameId, {
      npcId: sourceNpcId,
      folderCode: source.folderCode,
      targetNpcId,
      placement,
    });
    // Позиции из ответа — авторитетный порядок, применяем его сразу без перезапроса списка.
    const orders = new Map(result.positions.map((position) => [position.npcId, position.sortOrder]));
    npcs.value = npcs.value.map((npc) => {
      const sortOrder = orders.get(npc.id);

      return sortOrder === undefined ? npc : { ...npc, sortOrder };
    });
  });
}

function openSliderOfFile(file: ExplorerFile): void {
  const npc = npcOfFile(file);
  if (npc) openNpcSlider(npc);
}

function openVisibilityOfFile(file: ExplorerFile): void {
  const npc = npcOfFile(file);
  if (npc) void openVisibility(npc);
}

function openMigrationOfFile(file: ExplorerFile): void {
  const npc = npcOfFile(file);
  if (npc) void openMigration(npc);
}

async function onTagColorsSave(payload: { gameId: number; colors: { code: string; color: string }[] }): Promise<void> {
  await run(async () => {
    await getGameApi().setNpcTagColors(payload.gameId, payload.colors);
    colorsDialogOpen.value = false;
    await load();
    if (selectedNpc.value) selectedNpc.value = await getGameApi().getNpc(props.gameId, selectedNpc.value.id);
  });
}

function npcNeedsMigration(npc: GameNpc): boolean {
  return needsNpcMigration(npc, { rulesRevision: props.rulesRevision, spaceCode: props.spaceCode });
}

function npcListItemNeedsMigration(npc: GameNpcListItem): boolean {
  if (props.rulesRevision === null || props.spaceCode === null) return false;
  if (npc.rulesRevision == null || npc.spaceCode == null) return false;

  return npc.rulesRevision !== props.rulesRevision || npc.spaceCode !== props.spaceCode;
}

async function openMigration(npc: { id: number }): Promise<void> {
  await run(async () => {
    migrationTarget.value = await getGameApi().getNpc(props.gameId, npc.id);
  });
  cardOpen.value = false;
  migrationOpen.value = true;
}

function onCardMigrate(): void {
  if (selectedNpc.value) openMigration(selectedNpc.value);
}

function briefVisibility(): SheetVisibility {
  return [{ audience: 'all', sections: ['shortDescription'] }];
}

async function load(append = false): Promise<void> {
  const requestSequence = ++loadSequence;
  if (append) loadingMore.value = true;
  else loading.value = true;
  error.value = null;
  try {
    const query = tagFilter.toListQuery(
      props.gameId,
      filters.value,
      append ? (nextCursor.value ?? undefined) : undefined,
      npcFolders.value,
    );
    if (query.folderCodes === undefined && activeFolderCode.value !== null) {
      query.folderCodes = [activeFolderCode.value];
    }
    const result = await getGameApi().getNpcList(query);
    if (requestSequence !== loadSequence) return;
    npcs.value = append ? [...npcs.value, ...result.items] : result.items;
    nextCursor.value = result.nextCursor;
    facetTags.value = tagFilter.facetLabels(result.facets);
    connectRealtime();
  } catch (e) {
    if (requestSequence === loadSequence) error.value = e instanceof Error ? e.message : 'Не удалось загрузить НПС';
  } finally {
    if (requestSequence === loadSequence) {
      loading.value = false;
      loadingMore.value = false;
    }
  }
}

async function refreshRealtimeNpc(npcId: number): Promise<boolean> {
  const requestSequence = ++realtimeRequestSequence;
  if (selectedNpc.value?.id === npcId) {
    const updated = await getGameApi().getNpc(props.gameId, npcId);
    if (requestSequence !== realtimeRequestSequence) return false;

    npcs.value = npcs.value.map((npc) =>
      npc.id === npcId ? { ...npc, name: updated.name, actualVersion: updated.actualVersion } : npc,
    );
    selectedNpc.value = updated;

    return true;
  }

  const projection = await getGameApi().getRuntimeEntity(props.gameId, `npc:${npcId}`, 'summary');
  if (requestSequence !== realtimeRequestSequence || !projection) return false;

  npcs.value = npcs.value.map((npc) =>
    npc.id === npcId ? { ...npc, name: projection.summary.name, actualVersion: npc.actualVersion } : npc,
  );

  return true;
}

function onRealtimeEvent(event: GameRealtimeEvent): void {
  if (event.gameId !== props.gameId || event.eventKind !== 'npc.changed' || !event.entityKey) return;
  const [kind, rawId] = event.entityKey.split(':');
  const npcId = Number(rawId);
  if (kind !== 'npc' || !Number.isInteger(npcId)) return;
  realtimeApplyChain = realtimeApplyChain
    .then(async () => {
      if (event.cursor <= realtimeCursor) return;
      const refreshed = await refreshRealtimeNpc(npcId);
      if (!refreshed) {
        realtimeCursor = 0;
        await load();

        return;
      }
      realtimeCursor = event.cursor;
    })
    .catch(async (reason: unknown) => {
      actionError.value = reason instanceof Error ? reason.message : 'Не удалось обновить НПС';
      realtimeCursor = 0;
      await load();
    });
}

function connectRealtime(): void {
  stopRealtimeSubscription?.();
  stopRealtimeSubscription = props.active
    ? getGameRealtimePort().subscribe(props.gameId, onRealtimeEvent, (realtimeError) => {
        error.value = realtimeError.message;
      })
    : null;
}

function loadMore(): void {
  if (nextCursor.value && !loadingMore.value) void load(true);
}

async function run(action: () => Promise<void>): Promise<void> {
  actionError.value = null;
  try {
    await action();
  } catch (e) {
    actionError.value = e instanceof Error ? e.message : 'Не удалось выполнить действие';
  }
}

function openAdd(): void {
  adding.value = true;
  newName.value = '';
}

async function create(): Promise<void> {
  const name = newName.value.trim();
  if (!name) return;
  creating.value = true;
  await run(async () => {
    await getGameApi().createNpc(props.gameId, {
      name,
      shortDescription: null,
      fullDescription: null,
      tags: [],
      visibility: briefVisibility(),
      folderCode: activeFolderCode.value ?? '',
    });
    adding.value = false;
    await load();
  });
  creating.value = false;
}

function openPropose(): void {
  proposing.value = true;
  proposalName.value = '';
  proposalDescription.value = '';
}

async function propose(): Promise<void> {
  const name = proposalName.value.trim();
  if (!name) return;
  creating.value = true;
  await run(async () => {
    await getGameApi().proposeNpc(props.gameId, {
      name,
      shortDescription: proposalDescription.value.trim() || null,
      fullDescription: null,
      tags: [],
      visibility: briefVisibility(),
    });
    proposing.value = false;
    await load();
  });
  creating.value = false;
}

async function openCard(npc: GameNpcListItem): Promise<void> {
  await run(async () => {
    selectedNpc.value = await getGameApi().getNpc(props.gameId, npc.id);
    cardOpen.value = true;
  });
}

async function onNpcTranslated(): Promise<void> {
  await load();
  const id = selectedNpc.value?.id ?? migrationTarget.value?.id;
  if (id === undefined) return;
  const updated = await getGameApi().getNpc(props.gameId, id);
  selectedNpc.value = updated;
}

async function onMassTranslated(): Promise<void> {
  await load();
  const id = selectedNpc.value?.id;
  if (id === undefined) return;
  selectedNpc.value = await getGameApi().getNpc(props.gameId, id);
}

function openNpcSlider(npc: GameNpcListItem): void {
  sliderNpcId.value = npc.id;
  npcSliderOpen.value = true;
}

async function handleSave(npcId: number, data: NpcCardData): Promise<void> {
  await run(async () => {
    const target = selectedNpc.value?.id === npcId ? selectedNpc.value : await getGameApi().getNpc(props.gameId, npcId);
    const updated = await getGameApi().updateNpc(npcId, {
      ...data,
      gameId: props.gameId,
      version: target.version,
      expectedNpcActualVersion: target.actualVersion,
    });
    await load();
    if (selectedNpc.value?.id === npcId) {
      selectedNpc.value = updated;
    }
  });
}

async function handleDelete(npcId: number): Promise<void> {
  await run(async () => {
    await getGameApi().deleteNpc(npcId);
    cardOpen.value = false;
    await load();
  });
}

async function openVisibility(npc: GameNpcListItem): Promise<void> {
  await run(async () => {
    visibilityTarget.value = await getGameApi().getNpc(props.gameId, npc.id);
    visibilityOpen.value = true;
  });
}

async function saveVisibility(visibility: SheetVisibility): Promise<void> {
  const target = visibilityTarget.value;
  if (!target) return;
  await run(async () => {
    const current = await getGameApi().getNpc(props.gameId, target.id);
    const updated = await getGameApi().updateNpc(target.id, {
      gameId: props.gameId,
      name: target.name,
      shortDescription: target.shortDescription,
      fullDescription: target.fullDescription,
      tags: target.tags.map((tag) => tag.label),
      visibility,
      version: current.version,
      expectedNpcActualVersion: current.actualVersion,
    });
    visibilityOpen.value = false;
    await load();
    if (selectedNpc.value?.id === target.id) {
      selectedNpc.value = updated;
    }
  });
}

// Перезагрузка при активации вкладки (лист/видимость НПС меняются и на других экранах).
watch(
  () => props.active,
  (value) => {
    if (value) {
      void loadFolders();
      void load();
      void loadPacks();
    } else {
      stopRealtimeSubscription?.();
      stopRealtimeSubscription = null;
    }
  },
  { immediate: true },
);

watch(
  () => props.gameId,
  () => {
    realtimeCursor = 0;
    realtimeApplyChain = Promise.resolve();
    stopRealtimeSubscription?.();
    stopRealtimeSubscription = null;
    if (props.active) {
      void loadFolders();
      void load();
    }
  },
);

onUnmounted(() => {
  stopRealtimeSubscription?.();
  stopRealtimeSubscription = null;
});
</script>

<template>
  <Teleport to="#editor-actions" defer>
    <template v-if="active">
      <v-btn v-if="canManage" variant="tonal" size="small" prepend-icon="mdi-palette" @click="colorsDialogOpen = true">
        Цвета тегов
      </v-btn>
      <v-btn
        v-if="canManage && rulesRevision !== null && spaceCode !== null"
        variant="tonal"
        size="small"
        prepend-icon="mdi-arrow-right-bold"
        @click="massMigrationOpen = true"
      >
        Перевести всех
      </v-btn>
      <v-btn-group
        v-if="canManage && !adding"
        class="npc-add-split"
        variant="tonal"
        color="primary"
        divided
        rounded="lg"
      >
        <v-btn size="small" prepend-icon="mdi-plus" @click="openAdd">Добавить НПС</v-btn>
        <v-menu location="bottom end">
          <template #activator="{ props: menuProps }">
            <v-btn
              v-bind="menuProps"
              size="small"
              class="npc-add-split__arrow"
              aria-label="Другие способы добавления"
              title="Другие способы добавления"
            >
              <v-icon size="18">mdi-chevron-down</v-icon>
            </v-btn>
          </template>
          <v-list density="compact">
            <v-list-item prepend-icon="mdi-plus" title="С нуля" @click="openAdd" />
            <v-list-item prepend-icon="mdi-account-group" title="Из бестиария" @click="openPicker" />
          </v-list>
        </v-menu>
      </v-btn-group>
      <v-btn
        v-if="isMember && !canManage && !proposing"
        variant="tonal"
        color="primary"
        size="small"
        prepend-icon="mdi-plus"
        @click="openPropose"
      >
        Предложить НПС
      </v-btn>
    </template>
  </Teleport>

  <div class="d-flex flex-column ga-4">
    <v-alert v-if="actionError" type="error" variant="tonal" density="compact">{{ actionError }}</v-alert>

    <v-card>
      <v-card-text class="pa-0">
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="ma-3">{{ error }}</v-alert>

        <div class="px-3 pt-3 pb-3">
          <FilterBar :fields="filterFields" :model-value="filters" @update:model-value="onFilterChange" />
        </div>

        <NpcFolderExplorer
          :folders="npcFolders"
          :files="explorerFiles"
          :counts="folderCounts"
          :active-code="activeFolderCode"
          :can-manage="canManage"
          :visible-codes="visibleFolderCodes"
          @folder-change="onFolderChange"
          @move="moveNpc"
          @reorder="onExplorerReorder"
          @open-file="onExplorerOpen"
          @request-move-file="onExplorerRequestMove"
          @save-folders="saveFolders"
        >
          <template #file-icon>
            <v-avatar color="primary" size="28" variant="tonal" class="flex-shrink-0">
              <v-icon size="small">mdi-account-question</v-icon>
            </v-avatar>
          </template>
          <template #file-extra="{ file }">
            <v-chip v-if="canManage && needsMigrationOfFile(file)" color="warning" variant="tonal" size="x-small">
              Требует перехода
            </v-chip>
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
            <v-btn
              v-if="canManage && needsMigrationOfFile(file)"
              size="x-small"
              variant="tonal"
              color="warning"
              @click.stop="openMigrationOfFile(file)"
            >
              Перевести
            </v-btn>
            <v-btn icon variant="text" size="x-small" title="Открыть лист НПС" @click.stop="openSliderOfFile(file)">
              <v-icon>mdi-account-details</v-icon>
            </v-btn>
            <v-btn
              v-if="canManage"
              icon
              variant="text"
              size="x-small"
              title="Видимость НПС"
              @click.stop="openVisibilityOfFile(file)"
            >
              <v-icon>mdi-eye-settings-outline</v-icon>
            </v-btn>
          </template>
        </NpcFolderExplorer>

        <!-- inline-добавление (ведущий) -->
        <div v-if="adding" class="d-flex align-center ga-2 px-3 pb-3">
          <v-text-field v-model="newName" label="Имя НПС" density="compact" hide-details @keydown.enter="create" />
          <v-btn color="primary" variant="tonal" size="small" :loading="creating" @click="create">Сохранить</v-btn>
          <v-btn variant="text" size="small" @click="adding = false">Отмена</v-btn>
        </div>

        <!-- inline-предложение (игрок) -->
        <div v-else-if="proposing" class="d-flex flex-column ga-2 px-3 pb-3">
          <v-text-field v-model="proposalName" label="Имя НПС" density="compact" hide-details />
          <v-text-field v-model="proposalDescription" label="Краткое описание" density="compact" hide-details />
          <div class="d-flex align-center ga-2">
            <v-btn color="primary" variant="tonal" size="small" :loading="creating" @click="propose">
              Отправить на модерацию
            </v-btn>
            <v-btn variant="text" size="small" @click="proposing = false">Отмена</v-btn>
          </div>
        </div>

        <div v-if="loading" class="d-flex justify-center pa-4">
          <v-progress-circular indeterminate width="2" size="28" color="primary" />
        </div>

        <div v-if="nextCursor && !loading" class="d-flex justify-center pa-3">
          <v-btn variant="text" size="small" :loading="loadingMore" @click="loadMore">Загрузить ещё</v-btn>
        </div>

        <div v-if="!loading && npcs.length === 0" class="text-center text-medium-emphasis pa-6">НПС не найдены</div>
      </v-card-text>
    </v-card>
  </div>

  <NpcCard
    v-if="selectedNpc"
    v-model:open="cardOpen"
    :npc="selectedNpc"
    :is-gm="canManage"
    :user="currentUser"
    :members="members"
    :space-id="spaceId"
    :rules-revision="rulesRevision"
    :needs-migration="npcNeedsMigration(selectedNpc)"
    @save="handleSave"
    @delete="handleDelete"
    @migrate="onCardMigrate"
    @tag-click="toggleTag"
  />

  <NpcMigrationDialog
    v-if="spaceId !== null && spaceCode !== null && rulesRevision !== null"
    v-model:open="migrationOpen"
    :game-space-id="spaceId"
    :game-space-code="spaceCode"
    :game-rules-revision="rulesRevision"
    :npc="migrationTarget"
    @applied="onNpcTranslated"
  />

  <NpcMassMigrationDialog
    v-if="spaceCode !== null && rulesRevision !== null"
    v-model:open="massMigrationOpen"
    :game-id="gameId"
    :space-code="spaceCode"
    :rules-revision="rulesRevision"
    @finished="onMassTranslated"
  />

  <SheetVisibilityDialog
    v-model:open="visibilityOpen"
    :title="`Видимость НПС — ${visibilityTarget?.name ?? ''}`"
    :visibility="visibilityTarget?.visibility ?? null"
    :members="members"
    @save="saveVisibility"
  />

  <NpcDetailSlider v-model:open="npcSliderOpen" :game-id="props.gameId" :npc-id="sliderNpcId" />

  <v-dialog v-model="moveDialogOpen" max-width="420">
    <v-card>
      <v-card-title class="text-subtitle-1">Переместить НПС в папку</v-card-title>
      <v-card-text>
        <v-select
          v-model="moveFolderCode"
          :items="[
            { label: 'Без папки', value: '' },
            ...npcFolders.map((folder) => ({
              label: npcFolderTreeService.path(npcFolders, folder.code),
              value: folder.code,
            })),
          ]"
          item-title="label"
          item-value="value"
          label="Папка"
          density="compact"
          hide-details
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="moveDialogOpen = false">Отмена</v-btn>
        <v-btn color="primary" variant="tonal" @click="moveNpcId !== null && moveNpc(moveNpcId, moveFolderCode)">
          Переместить
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <NpcTagColorsDialog
    v-model:open="colorsDialogOpen"
    :game-id="props.gameId"
    :tags="facetTags"
    @save="onTagColorsSave"
  />

  <BestiaryPicker
    v-if="pickerOpen"
    v-model:open="pickerOpen"
    :game-id="props.gameId"
    :spawn-creature="spawnFromBestiary"
    :packs="pickerSources"
    @spawned="onCreaturesSpawned"
  />
</template>

<style scoped>
.npc-brief {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>

<style>
/* Кнопка телепортируется в #editor-actions: scoped-стили до неё не доезжают. */
.npc-add-split.v-btn-group {
  --v-btn-height: 28px;
  height: var(--v-btn-height);
  overflow: hidden;
  gap: 0 !important;
  align-self: center;
}
.npc-add-split.v-btn-group .v-btn {
  border-radius: 0 !important;
  height: var(--v-btn-height) !important;
  min-width: 0;
}
.npc-add-split.v-btn-group .v-btn:first-child {
  border-top-left-radius: 8px !important;
  border-bottom-left-radius: 8px !important;
}
.npc-add-split.v-btn-group .v-btn:last-child {
  border-top-right-radius: 8px !important;
  border-bottom-right-radius: 8px !important;
}
.npc-add-split__arrow {
  padding-inline: 4px !important;
}
</style>
