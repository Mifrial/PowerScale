import type { CardTableSeatCreate } from '@/modules/Cards/CardTable/Dto/CardTableSeatCreate';

export interface CardTableCreateRequest {
  ruleset: string;
  mode: string;
  name: string;
  seats: CardTableSeatCreate[];
}
