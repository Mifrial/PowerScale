import type { CardLinkKind } from '@/modules/Cards/CardTable/Enum/CardLinkKind';

export interface CardTableLinkRequest {
  id: number;
  parentInstanceId: number;
  childInstanceId: number;
  kind: CardLinkKind;
  position?: number | null;
  expectedVersion: number;
  seatId?: number | null;
}
