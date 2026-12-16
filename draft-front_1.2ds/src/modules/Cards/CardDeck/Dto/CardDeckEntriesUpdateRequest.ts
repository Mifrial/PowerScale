import type { CardDeckEntryInput } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryInput';

export interface CardDeckEntriesUpdateRequest {
  id: number;
  entries: CardDeckEntryInput[];
}
