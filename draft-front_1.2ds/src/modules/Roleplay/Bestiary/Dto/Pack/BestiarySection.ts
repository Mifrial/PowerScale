/** Раздел пака. */
export interface BestiarySection {
  id: number;
  code: string;
  name: string;
  description: string;
  parentCode: string | null;
  sortOrder: number;
  icon: string;
}
