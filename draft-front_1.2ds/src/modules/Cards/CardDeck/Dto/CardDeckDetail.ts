import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import type { CardDeckEntryView } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryView';

export interface CardDeckDetail {
  deck: CardDeck;
  entries: CardDeckEntryView[];
}
