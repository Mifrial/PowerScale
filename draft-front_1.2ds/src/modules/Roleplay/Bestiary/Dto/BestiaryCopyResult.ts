import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryConflict } from '@/modules/Roleplay/Bestiary/Dto/BestiaryConflict';

/** Итог переноса: копия или conflicts вместе с перемапленными choices. */
export interface BestiaryCopyResult {
  creature: BestiaryCreature | null;
  conflicts: BestiaryConflict[];
  choices: Record<string, unknown>;
}
