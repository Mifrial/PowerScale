export interface CardTableSetSeatDeckRequest {
  id: number;
  seatId: number;
  deckId: number | null;
  expectedVersion: number;
}
