import { ref, watch, type Ref } from 'vue';
import type { GameFolder } from '@/modules/Roleplay/Game/Dto/Folder/GameFolder';
import type { GameWorldMap } from '@/modules/Roleplay/Game/Dto/GameWorldMap';
import type { GameWorldMapList } from '@/modules/Roleplay/Game/Dto/GameWorldMapList';
import type { GameWorldMapVisibility } from '@/modules/Roleplay/Game/Dto/GameWorldMap';
import { getGameMapApi } from '@/modules/Roleplay/Game/init';

/**
 * Набор карт игры в карточке: список, добавление, видимость и текущая карта.
 *
 * @param gameId Игра.
 * @param auto Загружать сразу; менеджер в play грузит по открытию.
 */
export function useGameMaps(gameId: Ref<number>, auto = true) {
  const maps = ref<GameWorldMap[]>([]);
  const folders = ref<GameFolder[]>([]);
  const canManage = ref(false);
  const loading = ref(false);
  const busyId = ref<number | null>(null);
  const error = ref<string | null>(null);

  if (auto) watch(gameId, () => void load(), { immediate: true });
  else
    watch(gameId, () => {
      maps.value = [];
      folders.value = [];
    });

  async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      apply(await getGameMapApi().list(gameId.value));
      try {
        folders.value = await getGameMapApi().getFolders(gameId.value);
      } catch {
        // Папки — необязательная надстройка: список набора важнее дерева.
        folders.value = [];
      }
    } catch (exception) {
      error.value = messageOf(exception);
    } finally {
      loading.value = false;
    }
  }

  async function add(mapId: number): Promise<boolean> {
    return mutate(null, () => getGameMapApi().add(gameId.value, mapId));
  }

  async function remove(worldMapId: number): Promise<boolean> {
    return mutate(worldMapId, () => getGameMapApi().remove(gameId.value, worldMapId));
  }

  async function setVisibility(worldMapId: number, visibility: GameWorldMapVisibility): Promise<boolean> {
    return mutate(worldMapId, () => getGameMapApi().update(gameId.value, worldMapId, { visibility }));
  }

  async function setCurrent(worldMapId: number): Promise<boolean> {
    return mutate(worldMapId, () => getGameMapApi().update(gameId.value, worldMapId, { isCurrent: true }));
  }

  async function saveFolders(next: GameFolder[]): Promise<boolean> {
    loading.value = true;
    error.value = null;
    try {
      await getGameMapApi().saveFolders(gameId.value, next);
      await load();

      return true;
    } catch (exception) {
      error.value = messageOf(exception);

      return false;
    } finally {
      loading.value = false;
    }
  }

  async function moveToFolder(worldMapId: number, folderCode: string): Promise<boolean> {
    busyId.value = worldMapId;
    error.value = null;
    try {
      await getGameMapApi().moveToFolder(gameId.value, worldMapId, folderCode);
      await load();

      return true;
    } catch (exception) {
      error.value = messageOf(exception);

      return false;
    } finally {
      busyId.value = null;
    }
  }

  async function mutate(id: number | null, action: () => Promise<GameWorldMapList>): Promise<boolean> {
    busyId.value = id;
    error.value = null;
    try {
      apply(await action());

      return true;
    } catch (exception) {
      error.value = messageOf(exception);

      return false;
    } finally {
      busyId.value = null;
    }
  }

  function apply(list: GameWorldMapList): void {
    maps.value = list.maps;
    canManage.value = list.canManage;
  }

  function messageOf(exception: unknown): string {
    return exception instanceof Error ? exception.message : 'Не удалось загрузить карты игры';
  }

  return {
    maps,
    folders,
    canManage,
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
  };
}
