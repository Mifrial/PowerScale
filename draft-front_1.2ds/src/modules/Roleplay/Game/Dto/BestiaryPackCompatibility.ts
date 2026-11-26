import type { BestiaryPackCompatibilityCreature } from '@/modules/Roleplay/Game/Dto/BestiaryPackCompatibilityCreature';
import type { BestiaryPackCompatibilityRule } from '@/modules/Roleplay/Game/Dto/BestiaryPackCompatibilityRule';

/** Отчёт совместимости вариации пака и ревизии игры. */
export interface BestiaryPackCompatibility {
  gameSpaceId: number;
  gameSpaceCode: string;
  gameRevision: number;
  variationSpaceId: number;
  variationSpaceCode: string;
  variationRevision: number;
  matchPercent: number;
  sourceCount: number;
  targetCount: number;
  commonCount: number;
  changedCodes: string[];
  addedCodes: string[];
  removedCodes: string[];
  ruleItems: BestiaryPackCompatibilityRule[];
  total: number;
  unchanged: number;
  changed: number;
  conflicted: number;
  items: BestiaryPackCompatibilityCreature[];
  truncated: boolean;
}
