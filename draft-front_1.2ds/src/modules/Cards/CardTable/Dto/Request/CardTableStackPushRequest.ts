export interface CardTableStackPushRequest {
  id: number;
  cardId: number;
  stackZoneId: number;
  expectedVersion: number;
  seatId?: number | null;
}
