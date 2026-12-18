export interface CardTableUnlinkRequest {
  id: number;
  linkId: number;
  expectedVersion: number;
  seatId?: number | null;
}
