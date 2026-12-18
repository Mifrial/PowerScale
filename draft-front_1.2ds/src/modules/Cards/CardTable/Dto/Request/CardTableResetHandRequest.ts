export interface CardTableResetHandRequest {
  id: number;
  handZoneId: number;
  graveyardZoneId: number;
  expectedVersion: number;
  seatId?: number | null;
}
