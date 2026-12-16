export interface CardTableSeatRecord {
  id: number;
  tableId: number;
  position: number;
  userId: number | null;
  reservedUserId: number | null;
  deckId: number | null;
}
