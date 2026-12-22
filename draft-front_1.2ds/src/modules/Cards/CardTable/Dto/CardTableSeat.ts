import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';

export interface CardTableSeat {
  id: number;
  position: number;
  turnOrder?: number | null;
  userId: number | null;
  reservedUserId: number | null;
  deckId: number | null;
  isHost: boolean;
  handCount: number;
  counters: Counter[];
}
