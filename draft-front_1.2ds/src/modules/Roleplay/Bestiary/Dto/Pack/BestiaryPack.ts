import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';

/** Пак существ. */
export interface BestiaryPack {
  id: number;
  code: string;
  name: string;
  description: string;
  icon: string;
  scope: BestiaryScope;
  ownerId: number | null;
  active: boolean;
  sortOrder: number;
  canWrite: boolean;
}
