import type { Counter } from '@/modules/Cards/CardTable/Dto/Counter';
import type { ZoneKind } from '@/modules/Cards/Card/Enum/ZoneKind';
import type { ZoneScope } from '@/modules/Cards/Card/Enum/ZoneScope';
import type { ZoneVisibility } from '@/modules/Cards/Card/Enum/ZoneVisibility';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';

export interface CardTableZone {
  id: number;
  seatId: number | null;
  code: string;
  title: string;
  scope: ZoneScope;
  kind: ZoneKind;
  visibility: ZoneVisibility;
  ownerOnly: boolean;
  active: boolean;
  publicFace: boolean;
  position: number;
  count: number;
  hidden: boolean;
  counters: Counter[];
  cards: CardInstanceView[];
}
