export interface CardTableDealSharedRequest {
  id: number;
  deckZoneId: number;
  targetZoneId: number;
  expectedVersion: number;
  seatId?: number | null;
}
