/** Вхождение существа в вариацию пака. */
export interface BestiaryPackCreature {
  id: number;
  variationId: number;
  creatureId: number;
  sectionCode: string | null;
  sortOrder: number;
  creatureName: string;
}
