export interface CardTableUpdateRequest {
  id: number;
  name: string;
  expectedVersion: number;
  seatId?: number | null;
}
