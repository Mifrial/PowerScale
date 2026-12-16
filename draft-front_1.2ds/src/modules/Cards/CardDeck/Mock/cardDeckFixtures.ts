import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import type { CardDeckEntry } from '@/modules/Cards/CardDeck/Dto/CardDeckEntry';

export const cardDeckFixtures: { decks: CardDeck[]; entries: CardDeckEntry[] } = {
  decks: [
    {
      id: 1,
      ownerId: 1,
      ruleset: 'dki',
      mode: 'commander',
      name: 'Колода Некроманта',
      active: true,
      createdAt: 1_767_225_600,
      updatedAt: 1_767_225_600,
    },
    {
      id: 2,
      ownerId: 2,
      ruleset: 'duel',
      mode: 'arena',
      name: 'Колода дуэли',
      active: true,
      createdAt: 1_767_225_600,
      updatedAt: 1_767_225_600,
    },
  ],
  entries: [
    { deckId: 1, definitionId: 1, count: 1 },
    { deckId: 1, definitionId: 2, count: 2 },
    { deckId: 1, definitionId: 3, count: 2 },
    { deckId: 2, definitionId: 5, count: 1 },
    { deckId: 2, definitionId: 6, count: 3 },
  ],
};
