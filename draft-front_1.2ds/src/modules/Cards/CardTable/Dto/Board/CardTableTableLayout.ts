import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { CardTableZoneGroup } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneGroup';

export interface CardTableTableLayout {
  stackZones: CardTableZone[];
  battlefieldZones: CardTableZone[];
  pileZones: CardTableZone[];
  otherZones: CardTableZone[];
  groups: CardTableZoneGroup[];
}
