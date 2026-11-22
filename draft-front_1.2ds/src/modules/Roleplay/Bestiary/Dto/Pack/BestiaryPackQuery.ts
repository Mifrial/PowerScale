import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';

/** Фильтр списка паков. */
export interface BestiaryPackQuery {
  scope: BestiaryScope;
  query?: string;
  cursor?: number;
  limit?: number;
}
