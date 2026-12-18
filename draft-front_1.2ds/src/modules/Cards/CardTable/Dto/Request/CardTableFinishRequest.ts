export interface CardTableFinishRequest {
  id: number;
  expectedVersion: number;
  seatId?: number | null;
}
