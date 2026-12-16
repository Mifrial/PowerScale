export interface CardInstance {
  id: number;
  zoneId: number;
  definitionId: number | null;
  sourceInstanceId: number | null;
  ownerSeatId: number | null;
  controllerSeatId: number | null;
  faceUp: boolean;
  rotated: boolean;
  isToken: boolean;
  position: number;
}
