import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';

export interface CardDeckPage {
  items: CardDeck[];
  total: number;
}
