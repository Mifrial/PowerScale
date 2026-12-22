export interface CardTableStartRequest {
  id: number;
  expectedVersion: number;
  seatId?: number | null;
  randomTurnOrder?: boolean;
}
