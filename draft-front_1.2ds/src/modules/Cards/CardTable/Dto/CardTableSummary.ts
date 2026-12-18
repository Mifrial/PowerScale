import type { CardTableRelation } from '@/modules/Cards/CardTable/Enum/CardTableRelation';
import type { TableStatus } from '@/modules/Cards/CardTable/Enum/TableStatus';

export interface CardTableSummary {
  id: number;
  hostId: number;
  ruleset: string;
  mode: string;
  hotSeat: boolean;
  name: string;
  status: TableStatus;
  version: number;
  seatCount: number;
  occupiedSeatCount: number;
  freeSeatCount: number;
  mySeatId: number | null;
  relation: CardTableRelation;
  createdAt: number;
  updatedAt: number;
}
