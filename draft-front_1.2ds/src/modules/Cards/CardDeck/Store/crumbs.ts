import { defineStore } from 'pinia';
import { ref } from 'vue';

export const useCardDeckCrumbStore = defineStore('cardDeckCrumbs', () => {
  const deckTitles = ref<Record<string, string>>({});

  function setDeckTitle(deckId: string | number, title: string): void {
    deckTitles.value[String(deckId)] = title;
  }

  function getDeckTitle(deckId: string | number): string | null {
    return deckTitles.value[String(deckId)] ?? null;
  }

  return { setDeckTitle, getDeckTitle };
});
