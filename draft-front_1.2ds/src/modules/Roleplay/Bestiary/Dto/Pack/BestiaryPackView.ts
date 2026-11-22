import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';

/** Полный вид пака. */
export interface BestiaryPackView {
  pack: BestiaryPack;
  sections: BestiarySection[];
  variations: BestiaryPackVariation[];
  creatures: BestiaryPackCreature[];
}
