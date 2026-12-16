import { defineStore } from 'pinia';
import { ref } from 'vue';

export const useCardTableCrumbStore = defineStore('cardTableCrumbs', () => {
  const tableTitles = ref<Record<string, string>>({});

  function setTableTitle(tableId: string | number, title: string): void {
    tableTitles.value[String(tableId)] = title;
  }

  function getTableTitle(tableId: string | number): string | null {
    return tableTitles.value[String(tableId)] ?? null;
  }

  return { setTableTitle, getTableTitle };
});
