export interface CardTableTransferCardRequest {
  id: number;
  cardId: number;
  targetZoneId: number;
  expectedVersion: number;
  seatId?: number | null;
}
