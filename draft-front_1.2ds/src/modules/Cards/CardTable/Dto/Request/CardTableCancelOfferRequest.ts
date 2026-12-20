export interface CardTableCancelOfferRequest {
  id: number;
  offerId: number;
  expectedVersion: number;
  seatId?: number | null;
}
