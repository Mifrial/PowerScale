export interface CardTableShuffleDeckRequest {
  id: number;
  zoneId: number;
  expectedVersion: number;
  seatId?: number | null;
}
