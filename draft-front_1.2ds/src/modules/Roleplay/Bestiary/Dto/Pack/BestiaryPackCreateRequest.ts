import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';

/** Вход создания пака. */
export interface BestiaryPackCreateRequest {
  code: string;
  name: string;
  description: string;
  icon: string;
  scope: BestiaryScope;
  sortOrder: number;
}
