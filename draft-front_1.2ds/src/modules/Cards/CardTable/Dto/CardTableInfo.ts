import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';

import type { TableStatus } from '@/modules/Cards/CardTable/Enum/TableStatus';

export interface CardTableInfo {
  id: number;
  hostId: number;
  ruleset: string;
  mode: string;
  hotSeat: boolean;
  name: string;
  status: TableStatus;
  version: number;
  chatId: number | null;
  turnSeatId: number | null;
  round: number;
  phase: string;
  createdAt: number;
  updatedAt: number;
  counters: Counter[];
}
