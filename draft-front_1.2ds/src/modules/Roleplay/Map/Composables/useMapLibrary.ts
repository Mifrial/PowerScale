import { computed, ref, toValue, watch } from 'vue';
import type { MaybeRefOrGetter } from 'vue';
import type { MapFolder } from '@/modules/Roleplay/Map/Dto/MapFolder';
import type { MapLibrary } from '@/modules/Roleplay/Map/Dto/MapLibrary';
import type { MapMeta } from '@/modules/Roleplay/Map/Dto/MapMeta';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import type { MapSnapshot } from '@/modules/Roleplay/Map/Dto/MapSnapshot';
import type { SaveMapLibraryData } from '@/modules/Roleplay/Map/Dto/SaveMapLibraryData';
import { getMapApi } from '@/modules/Roleplay/Map/init';
import { MapApiError } from '@/modules/Roleplay/Map/Service/MapApiError';

const PAGE_LIMIT = 200;

/**
 * Библиотека карт: папки, счётчики, поиск, перенос и настройки.
 */
export function useMapLibrary(ownerId: MaybeRefOrGetter<number | undefined> = undefined) {
  const library = ref<MapLibrary | null>(null);
  const folders = ref<MapFolder[]>([]);
  const maps = ref<MapSummary[]>([]);
  const total = ref(0);
  /** Активная папка: '' — корень («Без папки»), null — все карты. */
  const activeFolderCode = ref<string | null>('');
  const searchQuery = ref('');
  const isArchived = ref(false);
  const loading = ref(false);
  const error = ref<string | null>(null);

  let sequence = 0;

  const canEdit = computed(() => library.value?.canEdit === true);
  const isOwner = computed(() => library.value?.isOwner === true);
  const counts = computed<Record<string, number>>(() =>
    Object.fromEntries(folders.value.map((folder) => [folder.code, folder.count ?? 0])),
  );
  const canCreate = computed(() => canEdit.value);
  const targetFolderCode = computed(() => activeFolderCode.value ?? '');

  /** Загружает библиотеку, папки и текущую страницу карт. */
  async function load(): Promise<void> {
    const request = ++sequence;
    loading.value = true;
    error.value = null;
    try {
      const resolvedOwnerId = toValue(ownerId);
      const query = {
        ...(resolvedOwnerId === undefined ? {} : { ownerId: resolvedOwnerId }),
        ...(searchQuery.value.trim() === '' ? {} : { q: searchQuery.value.trim() }),
        isArchived: isArchived.value,
      };
      const [libraryView, page] = await Promise.all([
        getMapApi().getLibrary(query),
        getMapApi().findPage({
          limit: PAGE_LIMIT,
          offset: 0,
          ...(resolvedOwnerId === undefined ? {} : { ownerId: resolvedOwnerId }),
          ...(activeFolderCode.value === null ? {} : { folderCode: activeFolderCode.value }),
          ...(searchQuery.value.trim() === '' ? {} : { q: searchQuery.value.trim() }),
          isArchived: isArchived.value,
        }),
      ]);
      if (request !== sequence) return;
      library.value = libraryView.library;
      folders.value = libraryView.folders;
      maps.value = page.items;
      total.value = page.total;
      if (
        activeFolderCode.value !== null &&
        activeFolderCode.value !== '' &&
        !libraryView.folders.some((folder) => folder.code === activeFolderCode.value)
      ) {
        activeFolderCode.value = null;
      }
    } catch (caught) {
      if (request !== sequence) return;
      error.value = caught instanceof MapApiError ? caught.message : 'Не удалось загрузить библиотеку карт';
    } finally {
      if (request === sequence) loading.value = false;
    }
  }

  /** Перечитывает только список карт активной папки. */
  async function loadMaps(): Promise<void> {
    const request = ++sequence;
    loading.value = true;
    error.value = null;
    try {
      const resolvedOwnerId = toValue(ownerId);
      const page = await getMapApi().findPage({
        limit: PAGE_LIMIT,
        offset: 0,
        ...(resolvedOwnerId === undefined ? {} : { ownerId: resolvedOwnerId }),
        ...(activeFolderCode.value === null ? {} : { folderCode: activeFolderCode.value }),
        ...(searchQuery.value.trim() === '' ? {} : { q: searchQuery.value.trim() }),
        isArchived: isArchived.value,
      });
      if (request !== sequence) return;
      maps.value = page.items;
      total.value = page.total;
    } catch (caught) {
      if (request !== sequence) return;
      error.value = caught instanceof MapApiError ? caught.message : 'Не удалось загрузить карты';
    } finally {
      if (request === sequence) loading.value = false;
    }
  }

  /** Переключает папку и перечитывает карты. */
  function setFolder(code: string | null): void {
    activeFolderCode.value = code;
    void loadMaps();
  }

  /** Меняет поиск и перечитывает библиотеку со счётчиками. */
  function setSearch(value: string): void {
    searchQuery.value = value;
    void load();
  }

  /** Меняет поиск и архив одним перечитыванием. */
  function applyFilters(search: string, archived: boolean): void {
    searchQuery.value = search;
    isArchived.value = archived;
    void load();
  }

  /** Переключает архив и перечитывает библиотеку. */
  function setArchived(value: boolean): void {
    isArchived.value = value;
    void load();
  }

  /** Создаёт карту в активной папке. */
  async function createMap(meta: MapMeta): Promise<MapSummary> {
    const result = await getMapApi().save({
      folderCode: targetFolderCode.value,
      map: emptySnapshot(meta),
    });
    await load();

    return result;
  }

  /** Архивирует карту и обновляет счётчики. */
  async function archiveMap(mapId: number): Promise<void> {
    await getMapApi().archive(mapId);
    await load();
  }

  /** Переносит карту в папку. */
  async function moveMap(mapId: number, folderCode: string): Promise<void> {
    await getMapApi().moveToFolder(mapId, folderCode);
    await load();
  }

  /** Полностью заменяет дерево папок. */
  async function saveFolders(nextFolders: MapFolder[]): Promise<void> {
    await getMapApi().saveFolders(nextFolders);
    await load();
  }

  /** Сохраняет настройки библиотеки. */
  async function saveLibrary(data: SaveMapLibraryData): Promise<void> {
    library.value = await getMapApi().saveLibrary(data);
    await load();
  }

  watch(
    () => toValue(ownerId),
    () => {
      activeFolderCode.value = '';
      void load();
    },
  );

  return {
    library,
    folders,
    maps,
    total,
    activeFolderCode,
    searchQuery,
    isArchived,
    loading,
    error,
    canEdit,
    isOwner,
    canCreate,
    counts,
    load,
    loadMaps,
    setFolder,
    setSearch,
    setArchived,
    applyFilters,
    createMap,
    archiveMap,
    moveMap,
    saveFolders,
    saveLibrary,
  };
}

/**
 * Пустой снимок новой карты.
 */
function emptySnapshot(meta: MapMeta): MapSnapshot {
  return {
    name: meta.name,
    description: meta.description,
    visibility: meta.visibility,
    fillOpacity: meta.fillOpacity,
    variants: [
      {
        id: -1,
        label: 'Основная',
        fromMinutes: null,
        sortOrder: 0,
        filePublicId: null,
        millimetersPerPixel: null,
        isDefault: true,
      },
    ],
    nodes: [],
    areas: [],
    groups: [],
    lines: [],
    symbols: [],
  };
}
