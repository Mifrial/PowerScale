export interface CardTableSetReservationRequest {
  id: number;
  seatId: number;
  reservedUserId: number | null;
  expectedVersion: number;
}
