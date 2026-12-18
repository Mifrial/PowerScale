export interface CardTableMoveCardRequest {
  id: number;
  cardId: number;
  targetZoneId: number;
  targetPosition: number;
  expectedVersion: number;
  seatId?: number | null;
  faceUp?: boolean;
}
