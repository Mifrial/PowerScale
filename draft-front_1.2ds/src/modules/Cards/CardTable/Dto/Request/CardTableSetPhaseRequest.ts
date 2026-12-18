export interface CardTableSetPhaseRequest {
  id: number;
  phase: string;
  expectedVersion: number;
  seatId?: number | null;
}
