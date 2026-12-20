import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';

export type CardTableOfferClaimKind = 'take' | 'play';

export interface CardTableOfferClaim {
  seatId: number;
  kind: CardTableOfferClaimKind;
}

export interface CardTableOffer {
  id: number;
  fromSeatId: number;
  targetSeatId: number | null;
  faceUp: boolean;
  mine: boolean;
  card: CardInstanceView | null;
  claim: CardTableOfferClaim | null;
  claimPending: boolean;
}
