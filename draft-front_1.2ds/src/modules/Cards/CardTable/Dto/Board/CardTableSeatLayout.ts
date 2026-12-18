import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardTableZoneGroup } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneGroup';

export interface CardTableSeatLayout {
  seat: CardTableSeat;
  label: string;
  isActive: boolean;
  isTurn: boolean;
  isHotSeat: boolean;
  handZones: CardTableZone[];
  handCount: number;
  battlefieldZones: CardTableZone[];
  pileZones: CardTableZone[];
  stackZones: CardTableZone[];
  groups: CardTableZoneGroup[];
}
