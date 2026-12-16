export interface CardTableFlipCardRequest {
  id: number;
  cardId: number;
  faceUp: boolean;
  expectedVersion: number;
}
