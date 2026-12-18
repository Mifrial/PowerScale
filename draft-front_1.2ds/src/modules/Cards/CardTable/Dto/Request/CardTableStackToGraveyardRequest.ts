export interface CardTableStackToGraveyardRequest {
  id: number;
  stackZoneId: number;
  graveyardZoneId: number;
  expectedVersion: number;
  seatId?: number | null;
}
