import { defineStore } from 'pinia';
import { ref } from 'vue';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import type { StandeeCreateRequest } from '@/modules/Roleplay/Standee/Dto/StandeeCreateRequest';
import type { StandeeFrameWrite } from '@/modules/Roleplay/Standee/Dto/StandeeFrameWrite';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';
import type { StandeePageQuery } from '@/modules/Roleplay/Standee/Dto/StandeePageQuery';
import type { StandeeUpdateRequest } from '@/modules/Roleplay/Standee/Dto/StandeeUpdateRequest';
import { getStandeeApi } from '@/modules/Roleplay/Standee/init';
import { useStandeeCatalogStore } from '@/modules/Roleplay/Standee/Store/standeeCatalog';

/**
 * Админка наборов моделек.
 *
 * Каталог сцены — отдельный стор: после каждой правки он перезапрашивается,
 * иначе карта продолжит рисовать старый public id или геометрию.
 */
export const useStandeeAdminStore = defineStore('standeeAdmin', () => {
  const packs = ref<StandeePack[]>([]);
  const total = ref(0);
  const current = ref<StandeePack | null>(null);
  const loading = ref(false);
  const error = ref<string | null>(null);
  const saving = ref(false);

  let pageRequest = 0;

  /** Применяет свежий набор к списку и текущей карточке. */
  function apply(pack: StandeePack): void {
    const index = packs.value.findIndex((entry) => entry.id === pack.id);
    if (index !== -1) packs.value[index] = pack;
    if (current.value?.id === pack.id) current.value = pack;
  }

  /** Освежает общий каталог сцены после записи. */
  async function refreshCatalog(): Promise<void> {
    await useStandeeCatalogStore().load();
  }

  /** Загружает страницу для списка. */
  async function fetchPage(query: StandeePageQuery, signal?: AbortSignal): Promise<void> {
    const sequence = ++pageRequest;
    loading.value = true;
    error.value = null;
    try {
      const page = await getStandeeApi().findPage(query, signal);
      if (sequence !== pageRequest) return;
      packs.value = page.items;
      total.value = page.total;
    } catch (caught) {
      if (sequence !== pageRequest) return;
      if (caught instanceof DOMException && caught.name === 'AbortError') return;
      error.value = caught instanceof Error ? caught.message : 'Не удалось загрузить наборы';
    } finally {
      if (sequence === pageRequest) loading.value = false;
    }
  }

  /** Загружает карточку редактора. */
  async function fetchPack(id: number, signal?: AbortSignal): Promise<StandeePack> {
    loading.value = true;
    error.value = null;
    try {
      const pack = await getStandeeApi().get(id, signal);
      current.value = pack;
      apply(pack);

      return pack;
    } catch (caught) {
      if (caught instanceof DOMException && caught.name === 'AbortError') throw caught;
      error.value = caught instanceof Error ? caught.message : 'Не удалось загрузить набор';
      throw caught;
    } finally {
      loading.value = false;
    }
  }

  /** Создаёт набор. */
  async function createPack(request: StandeeCreateRequest): Promise<StandeePack> {
    saving.value = true;
    try {
      const pack = await getStandeeApi().create(request);
      packs.value = [...packs.value, pack];
      total.value += 1;
      current.value = pack;
      await refreshCatalog();

      return pack;
    } finally {
      saving.value = false;
    }
  }

  /** Меняет набор. */
  async function updatePack(id: number, patch: StandeeUpdateRequest): Promise<StandeePack> {
    saving.value = true;
    try {
      const pack = await getStandeeApi().update(id, patch);
      apply(pack);
      await refreshCatalog();

      return pack;
    } finally {
      saving.value = false;
    }
  }

  /** Ставит готовый ассет кадра. */
  async function setFrame(
    packId: number,
    view: SceneStandeeView,
    request: StandeeFrameWrite & { assetId: number },
  ): Promise<StandeePack> {
    saving.value = true;
    try {
      const pack = await getStandeeApi().setFrame(packId, view, request);
      apply(pack);
      await refreshCatalog();

      return pack;
    } finally {
      saving.value = false;
    }
  }

  /** Заменяет файл кадра. */
  async function replaceFrame(
    packId: number,
    view: SceneStandeeView,
    request: StandeeFrameWrite & { filePublicId: string },
  ): Promise<StandeePack> {
    saving.value = true;
    try {
      const pack = await getStandeeApi().replaceFrame(packId, view, request);
      apply(pack);
      await refreshCatalog();

      return pack;
    } finally {
      saving.value = false;
    }
  }

  /** Снимает или возвращает набор в выбор. */
  async function setListed(packId: number, listed: boolean): Promise<StandeePack> {
    saving.value = true;
    try {
      const pack = await getStandeeApi().setListed(packId, listed);
      apply(pack);
      await refreshCatalog();

      return pack;
    } finally {
      saving.value = false;
    }
  }

  /** Отключает набор. */
  async function disable(packId: number): Promise<void> {
    saving.value = true;
    try {
      await getStandeeApi().disable(packId);
      const pack = current.value?.id === packId ? current.value : packs.value.find((entry) => entry.id === packId);
      if (pack !== undefined && pack !== null) {
        pack.isActive = false;
        pack.isListed = false;
      }
      await refreshCatalog();
    } finally {
      saving.value = false;
    }
  }

  /** Сбрасывает состояние редактора. */
  function clearCurrent(): void {
    current.value = null;
  }

  return {
    packs,
    total,
    current,
    loading,
    error,
    saving,
    fetchPage,
    fetchPack,
    createPack,
    updatePack,
    setFrame,
    replaceFrame,
    setListed,
    disable,
    clearCurrent,
  };
});
