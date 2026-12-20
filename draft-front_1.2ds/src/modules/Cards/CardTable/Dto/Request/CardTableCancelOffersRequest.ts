export interface CardTableCancelOffersRequest {
  id: number;
  expectedVersion: number;
  seatId?: number | null;
}
