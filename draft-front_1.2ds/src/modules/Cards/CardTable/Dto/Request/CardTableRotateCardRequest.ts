export interface CardTableRotateCardRequest {
  id: number;
  cardId: number;
  rotated: boolean;
  expectedVersion: number;
  seatId?: number | null;
}
