export interface CardTableRemoveSeatRequest {
  id: number;
  seatId: number;
  expectedVersion: number;
  activeSeatId?: number | null;
}
