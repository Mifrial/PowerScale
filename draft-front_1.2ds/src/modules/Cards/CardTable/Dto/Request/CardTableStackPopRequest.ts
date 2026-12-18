export interface CardTableStackPopRequest {
  id: number;
  stackZoneId: number;
  targetZoneId: number;
  expectedVersion: number;
  seatId?: number | null;
}
