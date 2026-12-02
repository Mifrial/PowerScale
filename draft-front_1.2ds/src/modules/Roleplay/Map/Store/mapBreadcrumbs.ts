import { defineStore } from 'pinia';
import { ref } from 'vue';
import { FolderTreeService } from '@/modules/Core/UI/Service/FolderTreeService';
import type { MapSummary } from '@/modules/Roleplay/Map/Dto/MapSummary';
import { getMapApi } from '@/modules/Roleplay/Map/init';

const folderTree = new FolderTreeService();

/**
 * Крошки открытой карты: имя карты и путь её папки.
 *
 * Маршрут знает только id, поэтому подписи складываются сюда после загрузки
 * снимка. Пока стор не совпадает по id, крошки показывают «Карта #N».
 */
export const useMapBreadcrumbsStore = defineStore('mapBreadcrumbs', () => {
  const id = ref<number | null>(null);
  const name = ref('');
  /** Путь папки от корня библиотеки; '' — карта без папки. */
  const folderName = ref('');

  let sequence = 0;

  /** Запоминает карту сразу, папку подтягивает из библиотеки владельца. */
  async function loadFor(map: MapSummary): Promise<void> {
    const request = ++sequence;
    id.value = map.id;
    name.value = map.name;
    folderName.value = '';
    if (map.folderCode === '') return;

    try {
      const view = await getMapApi().getLibrary({ ownerId: map.ownerId });
      if (request !== sequence) return;
      folderName.value = folderTree.path(view.folders, map.folderCode);
    } catch {
      // Папка — подсказка в крошках, а не данные карты: без неё остаётся имя.
    }
  }

  /** Обновляет имя после переименования в настройках. */
  function rename(mapId: number, nextName: string): void {
    if (id.value === mapId) name.value = nextName;
  }

  /** Сбрасывает подписи перед загрузкой другой карты. */
  function clear(): void {
    sequence += 1;
    id.value = null;
    name.value = '';
    folderName.value = '';
  }

  return { id, name, folderName, loadFor, rename, clear };
});
