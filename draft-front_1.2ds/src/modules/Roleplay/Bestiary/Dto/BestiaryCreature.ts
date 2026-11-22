import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import type { BestiaryVersion } from '@/modules/Roleplay/Bestiary/Dto/BestiaryVersion';
import type { BestiaryTag } from '@/modules/Roleplay/Bestiary/Dto/BestiaryTag';

/** Существо бестиария: шаблон бойца, а не заспавненный NPC. */
export interface BestiaryCreature {
  id: number;
  name: string;
  scope: BestiaryScope;
  ownerId: number | null;
  gameId: number | null;
  baseRaceCode: string | null;
  sourceCreatureId: number | null;
  version: BestiaryVersion;
  actualVersion: number;
  /** Теги шаблона; не наследуются заспавненными экземплярами. */
  tags: BestiaryTag[];
  /** Источник вхождения при выборке по вариациям паков. */
  variationId?: number;
}
