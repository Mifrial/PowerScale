import type { AbilitySection } from '@/modules/Roleplay/RuleSpace/Dto/AbilitySection';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/** Срезы трёх сторон мерджа. */
export interface RuleSpaceMergeSlice {
  revision: number;
  rules: Rule[];
  sections: AbilitySection[];
}

/** Контекст обновления игрового пространства из основного. */
export interface RuleSpaceMergeContext {
  base: RuleSpaceMergeSlice;
  source: RuleSpaceMergeSlice;
  target: RuleSpaceMergeSlice;
  inheritedFromSpaceId: number;
  inheritedRevision: number;
  mergeBaseRevision: number;
  sourceRevision: number;
}
