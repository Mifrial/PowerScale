export interface CardTableTokenConvertRequest {
  id: number;
  cardId: number;
  expectedVersion: number;
  seatId?: number | null;
}
