import type { CardTableSummary } from '@/modules/Cards/CardTable/Dto/CardTableSummary';

export interface CardTablePage {
  items: CardTableSummary[];
  total: number;
}
