import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';

export interface LinkRow {
  id: number;
  tableId: number;
  parentInstanceId: number;
  childInstanceId: number;
  kind: CardLinkKind;
  position: number;
}
