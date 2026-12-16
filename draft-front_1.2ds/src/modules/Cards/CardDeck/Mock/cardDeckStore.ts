import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import type { CardDeckEntry } from '@/modules/Cards/CardDeck/Dto/CardDeckEntry';
import { cardDeckFixtures } from '@/modules/Cards/CardDeck/Mock/cardDeckFixtures';

let decks: CardDeck[] = [];
let entries: CardDeckEntry[] = [];
let nextDeckId = 1;

function resetState(): void {
  decks = structuredClone(cardDeckFixtures.decks);
  entries = structuredClone(cardDeckFixtures.entries);
  nextDeckId = Math.max(0, ...decks.map((deck) => deck.id)) + 1;
}

resetState();

/** Общее in-memory состояние колод для моков Cards. */
export const cardDeckStore = {
  reset(): void {
    resetState();
  },

  getDecks(): CardDeck[] {
    return decks;
  },

  getEntries(): CardDeckEntry[] {
    return entries;
  },

  replaceEntries(nextEntries: CardDeckEntry[]): void {
    entries = nextEntries;
  },

  nextDeckId(): number {
    return nextDeckId++;
  },
};

/** Сбрасывает мок колод. */
export function resetMockCardDeckApi(): void {
  cardDeckStore.reset();
}
