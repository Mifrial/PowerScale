/** Вход правки пака. */
export interface BestiaryPackUpdateRequest {
  packId: number;
  name: string;
  description: string;
  icon: string;
  sortOrder: number;
}
