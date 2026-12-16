import type { TableSetupZoneChoice } from '@/modules/Cards/CardTable/Dto/TableSetupZoneChoice';

export interface TableSetupSeat {
  seatId: number;
  deckId: number | null;
  zones: TableSetupZoneChoice[];
}
