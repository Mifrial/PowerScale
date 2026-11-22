import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';

/** Вариация пака, подключённая к игре. */
export interface BestiaryPackAttachment {
  gameId: number;
  id: number;
  packId: number;
  packCode: string;
  packName: string;
  packScope: BestiaryScope;
  packActive: boolean;
  spaceId: number;
  spaceCode: string;
  revision: number;
  sourceVariationId: number | null;
  active: boolean;
  canWrite: boolean;
}
