export interface CardTableShowHandRequest {
  id: number;
  cardIds: number[];
  targetSeatId: number | null;
  faceUp: boolean;
  expectedVersion: number;
  seatId?: number | null;
}
