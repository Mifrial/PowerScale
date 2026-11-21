import type { AbilitySection } from '@/modules/Roleplay/RuleSpace/Dto/AbilitySection';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { RuleSpaceMergeConflict } from '@/modules/Roleplay/RuleSpace/Dto/RuleSpaceMergeConflict';
import type { RuleSpaceMergeSectionChoice } from '@/modules/Roleplay/RuleSpace/Dto/RuleSpaceMergeSectionChoice';

/** Результат трёхстороннего сравнения до выбора по конфликтам. */
export interface RuleSpaceMergePreview {
  added: Rule[];
  changed: Rule[];
  removedCodes: string[];
  conflicts: RuleSpaceMergeConflict[];
  sectionChoices: RuleSpaceMergeSectionChoice[];
  candidateRules: Rule[];
  candidateSections: AbilitySection[];
  targetRules: Rule[];
  targetSections: AbilitySection[];
  baseSections: AbilitySection[];
  sourceSections: AbilitySection[];
}
