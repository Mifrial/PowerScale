import { ref } from 'vue';
import type { User } from '@/modules/Core/User/Dto/User';
import { useUserCatalog } from '@/modules/Core/User/init';

/** Поиск пользователей для резерва стула через публичный каталог Core/User. */
export function useCardTableUserPicker() {
  const users = ref<User[]>([]);
  const loading = ref(false);
  const error = ref<string | null>(null);
  let timer: ReturnType<typeof setTimeout> | null = null;
  let requestId = 0;

  async function searchNow(queryText: string): Promise<void> {
    const current = ++requestId;
    loading.value = true;
    error.value = null;
    try {
      const page = await useUserCatalog().findPage({ limit: 20, offset: 0, q: queryText, active: true });
      if (current !== requestId) return;
      users.value = page.items;
    } catch {
      if (current !== requestId) return;
      error.value = 'Не удалось загрузить пользователей';
      users.value = [];
    } finally {
      if (current === requestId) loading.value = false;
    }
  }

  function search(queryText: string): void {
    if (timer !== null) clearTimeout(timer);
    timer = setTimeout(() => {
      void searchNow(queryText);
    }, 300);
  }

  return { users, loading, error, search, searchNow };
}
