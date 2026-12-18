import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';

export interface CardTableMoveTarget {
  zone: CardTableZone;
  seat: CardTableSeat | null;
  label: string;
  position: number;
  useStackPush: boolean;
}
