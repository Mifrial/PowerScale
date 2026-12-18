export interface CardTableTokenDeleteRequest {
  id: number;
  cardId: number;
  expectedVersion: number;
  seatId?: number | null;
}
