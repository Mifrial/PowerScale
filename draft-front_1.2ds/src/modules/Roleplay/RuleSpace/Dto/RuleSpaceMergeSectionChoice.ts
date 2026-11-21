import type { AbilitySection } from '@/modules/Roleplay/RuleSpace/Dto/AbilitySection';

/** Расхождение по секции каталога с выбором целого варианта. */
export interface RuleSpaceMergeSectionChoice {
  code: string;
  name: string;
  source: AbilitySection | null;
  target: AbilitySection | null;
  chosen: 'source' | 'target';
}
