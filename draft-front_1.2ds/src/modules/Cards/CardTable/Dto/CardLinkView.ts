import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';

export interface CardLinkView {
  id: number;
  parentInstanceId: number;
  childInstanceId: number;
  kind: CardLinkKind;
  position: number;
}
