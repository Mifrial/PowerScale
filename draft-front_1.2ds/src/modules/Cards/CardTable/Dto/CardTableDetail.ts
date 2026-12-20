import type { CardLinkView } from '@/modules/Cards/CardTable/Dto/CardLinkView';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardTableInfo } from '@/modules/Cards/CardTable/Dto/CardTableInfo';
import type { CardTableOffer } from '@/modules/Cards/CardTable/Dto/CardTableOffer';
import type { CardTableSeat } from '@/modules/Cards/CardTable/Dto/CardTableSeat';
import type { CardTableZone } from '@/modules/Cards/CardTable/Dto/CardTableZone';
import type { TableSetup } from '@/modules/Cards/CardTable/Dto/TableSetup';
import type { CardTableRelation } from '@/modules/Cards/CardTable/Enum/CardTableRelation';

export interface CardTableDetail {
  table: CardTableInfo;
  manifest: RuleSetManifest;
  seats: CardTableSeat[];
  setup: TableSetup | null;
  mySeatId: number | null;
  access: CardTableRelation;
  zones: CardTableZone[];
  links: CardLinkView[];
  offers?: CardTableOffer[];
}
