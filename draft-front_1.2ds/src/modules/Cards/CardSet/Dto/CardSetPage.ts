import type { CardSet } from '@/modules/Cards/CardSet/Dto/CardSet';

export interface CardSetPage {
  items: CardSet[];
  total: number;
}
