import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';

/** Страница паков. */
export interface BestiaryPackPage {
  items: BestiaryPack[];
  total: number;
}
