import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiaryConflict } from '@/modules/Roleplay/Bestiary/Dto/BestiaryConflict';

/** Итог создания вариации: вариация или конфликты remap. */
export interface PackVariationCreationResult {
  variation: BestiaryPackVariation | null;
  conflicts?: BestiaryConflict[];
  choices?: Record<string, unknown>;
}
