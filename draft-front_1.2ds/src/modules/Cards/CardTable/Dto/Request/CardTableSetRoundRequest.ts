export interface CardTableSetRoundRequest {
  id: number;
  round: number;
  expectedVersion: number;
  seatId?: number | null;
}
