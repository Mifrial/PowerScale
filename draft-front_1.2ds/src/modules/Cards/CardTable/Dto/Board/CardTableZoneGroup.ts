import type { ZoneKind } from '@/modules/Cards/Card/Enum/ZoneKind';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';

export interface CardTableZoneGroup {
  kind: ZoneKind;
  zones: CardTableZone[];
}
