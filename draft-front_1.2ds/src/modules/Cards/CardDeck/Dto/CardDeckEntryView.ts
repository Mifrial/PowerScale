import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';

export interface CardDeckEntryView {
  deckId: number;
  definitionId: number;
  count: number;
  sectionCode?: string | null;
  definition: CardDefinition;
  setName: string;
  setActive: boolean;
}
