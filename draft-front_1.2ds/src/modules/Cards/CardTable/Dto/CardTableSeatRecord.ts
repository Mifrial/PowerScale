export interface CardTableSeatRecord {
  id: number;
  tableId: number;
  position: number;
  turnOrder?: number | null;
  userId: number | null;
  reservedUserId: number | null;
  deckId: number | null;
}
