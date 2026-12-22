export interface CardTableSetTurnRequest {
  id: number;
  targetSeatId?: number;
  expectedVersion: number;
  seatId?: number | null;
  advance?: boolean;
}
