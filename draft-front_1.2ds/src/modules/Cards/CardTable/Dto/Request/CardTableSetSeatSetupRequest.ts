import type { TableSetupZoneChoice } from '@/modules/Cards/CardTable/Dto/TableSetupZoneChoice';

export interface CardTableSetSeatSetupRequest {
  id: number;
  seatId: number;
  zones: TableSetupZoneChoice[];
  expectedVersion: number;
}
