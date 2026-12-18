export interface CardTableUntapMineRequest {
  id: number;
  expectedVersion: number;
  seatId?: number | null;
}
