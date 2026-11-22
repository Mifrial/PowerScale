import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';

/** Вход bestiary.create: из расы или из другого существа. */
export interface BestiaryCreateRequest {
  name: string;
  scope: BestiaryScope;
  choices: Record<string, unknown>;
  baseRaceCode?: string;
  sourceCreatureId?: number;
  spaceId?: number;
  revision?: number;
  gameId?: number;
  tags?: string[];
}
