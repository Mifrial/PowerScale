import { defineStore } from 'pinia';
import { ref } from 'vue';

export const useCardSetCrumbStore = defineStore('cardSetCrumbs', () => {
  const setTitles = ref<Record<string, string>>({});

  function setSetTitle(setId: string | number, title: string): void {
    setTitles.value[String(setId)] = title;
  }

  function getSetTitle(setId: string | number): string | null {
    return setTitles.value[String(setId)] ?? null;
  }

  return { setSetTitle, getSetTitle };
});
