import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';

/** Фильтр пикера по вариациям паков. */
export interface BestiaryPackCreatureQuery {
  scope: BestiaryScope;
  variationIds: number[];
  query?: string;
  tags?: string[];
  cursor?: number;
  limit?: number;
}
