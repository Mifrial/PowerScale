import type { CardTableOfferClaimKind } from '@/modules/Cards/CardTable/Dto/CardTableOffer';

export interface CardTableClaimOfferRequest {
  id: number;
  offerId: number;
  kind: CardTableOfferClaimKind;
  expectedVersion: number;
  seatId?: number | null;
}
