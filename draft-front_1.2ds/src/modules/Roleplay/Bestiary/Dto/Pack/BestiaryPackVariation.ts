import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';

/** Вариация пака под пару мир/ревизия. */
export interface BestiaryPackVariation {
  id: number;
  packId: number;
  packCode: string;
  packName: string;
  packScope: BestiaryScope;
  packActive: boolean;
  spaceId: number;
  spaceCode: string;
  spaceName: string;
  revision: number;
  sourceVariationId: number | null;
  active: boolean;
  canWrite: boolean;
}
