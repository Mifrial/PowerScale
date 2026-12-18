export interface CardTableDrawTopRequest {
  id: number;
  deckZoneId: number;
  handZoneId: number;
  expectedVersion: number;
  seatId?: number | null;
}
