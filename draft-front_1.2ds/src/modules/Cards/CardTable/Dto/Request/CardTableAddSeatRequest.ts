export interface CardTableAddSeatRequest {
  id: number;
  position: number;
  expectedVersion: number;
  reservedUserId?: number | null;
  seatId?: number | null;
}
