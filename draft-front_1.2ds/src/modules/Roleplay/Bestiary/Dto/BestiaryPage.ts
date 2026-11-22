import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';

/** Страница доступных существ. */
export interface BestiaryPage {
  items: BestiaryCreature[];
  total: number;
}
