import type { TableSetupSeat } from '@/modules/Cards/CardTable/Dto/TableSetupSeat';
import type { TableSetupZoneChoice } from '@/modules/Cards/CardTable/Dto/TableSetupZoneChoice';

export interface TableSetup {
  seats: TableSetupSeat[];
  tableZones: TableSetupZoneChoice[];
}
