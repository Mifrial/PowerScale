export interface CardTableResolveOfferClaimRequest {
  id: number;
  offerId: number;
  accept: boolean;
  expectedVersion: number;
  seatId?: number | null;
}
