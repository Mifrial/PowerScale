import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';

export interface CardDefinitionPage {
  items: CardDefinition[];
  total: number;
}
