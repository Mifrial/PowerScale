import { computed, ref } from 'vue';
import type { MapLibraryCatalogItem } from '@/modules/Roleplay/Map/Dto/MapLibraryCatalogItem';
import { getMapApi } from '@/modules/Roleplay/Map/init';
import { MapApiError } from '@/modules/Roleplay/Map/Service/MapApiError';

const PAGE_LIMIT = 20;

/**
 * Каталог публичных библиотек карт: страница, поиск и пагинация.
 */
export function useMapLibraries() {
  const items = ref<MapLibraryCatalogItem[]>([]);
  const total = ref(0);
  const page = ref(1);
  const searchQuery = ref('');
  const loading = ref(false);
  const error = ref<string | null>(null);

  const pageCount = computed(() => Math.max(1, Math.ceil(total.value / PAGE_LIMIT)));

  /** Загружает текущую страницу каталога. */
  async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const result = await getMapApi().findLibraries({
        limit: PAGE_LIMIT,
        offset: (page.value - 1) * PAGE_LIMIT,
        ...(searchQuery.value.trim() === '' ? {} : { q: searchQuery.value.trim() }),
      });
      items.value = result.items;
      total.value = result.total;
    } catch (caught) {
      error.value = caught instanceof MapApiError ? caught.message : 'Не удалось загрузить библиотеки карт';
    } finally {
      loading.value = false;
    }
  }

  /** Переходит на страницу. */
  function setPage(value: number): void {
    page.value = value;
    void load();
  }

  /** Меняет поиск и возвращается на первую страницу. */
  function setSearch(value: string): void {
    searchQuery.value = value;
    page.value = 1;
    void load();
  }

  return {
    items,
    total,
    page,
    pageCount,
    searchQuery,
    loading,
    error,
    load,
    setPage,
    setSearch,
  };
}
