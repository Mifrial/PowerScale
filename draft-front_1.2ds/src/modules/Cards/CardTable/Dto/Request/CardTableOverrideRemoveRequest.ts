export interface CardTableOverrideRemoveRequest {
  id: number;
  cardId: number;
  field: string;
  expectedVersion: number;
}
