import type { TableSetupZoneChoice } from '@/modules/Cards/CardTable/Dto/TableSetupZoneChoice';

export interface CardTableSetTableSetupRequest {
  id: number;
  zones: TableSetupZoneChoice[];
  expectedVersion: number;
  seatId?: number | null;
}
