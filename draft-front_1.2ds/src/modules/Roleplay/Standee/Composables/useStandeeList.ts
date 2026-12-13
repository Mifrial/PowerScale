import { storeToRefs } from 'pinia';
import { useRouter } from 'vue-router';
import { useGridData } from '@/modules/Core/UI/Composables/useGridData';
import { columns } from '@/modules/Roleplay/Standee/Constant/Grid/standees/columns';
import { filterFields } from '@/modules/Roleplay/Standee/Constant/Grid/standees/filterFields';
import { useStandeeAdminStore } from '@/modules/Roleplay/Standee/Store/standeeAdmin';

/**
 * Список наборов моделек: серверная страница, клиентский грид по ней.
 *
 * Наборов десятки, а не тысячи; одна страница на 200 записей проще, чем
 * отдельный серверный фильтр для каждого поля.
 */
export function useStandeeList() {
  const router = useRouter();
  const store = useStandeeAdminStore();
  const { packs, loading, error } = storeToRefs(store);

  const grid = useGridData({
    mode: 'client',
    getItems: () => packs.value,
    fields: filterFields,
    columns,
  });

  function load(): void {
    void store.fetchPage({ limit: 200, offset: 0 });
  }

  function goCreate(): void {
    void router.push('/admin/standees/new');
  }

  function onRowAction(payload: { action: string; row: Record<string, unknown> }): void {
    if (payload.action !== 'open' && payload.action !== 'view-profile') return;
    const id = payload.row.id;
    if (typeof id !== 'number') return;
    void router.push(`/admin/standees/${id}/edit`);
  }

  return {
    loading,
    error,
    load,
    goCreate,
    onRowAction,
    sort: grid.sort,
    pagination: grid.pagination,
    filters: grid.filters,
    rows: grid.rows,
    total: grid.total,
    onSortChange: grid.onSortChange,
    onPaginationChange: grid.onPaginationChange,
    onFilterChange: grid.onFilterChange,
  };
}
