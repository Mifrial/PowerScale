import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/** Причина двухстороннего расхождения по правилу. */
export type RuleSpaceMergeConflictKind = 'added_both' | 'removed_changed' | 'changed_both' | 'changed_removed';

/** Расхождение, которое пользователь разрешает выбором версии. */
export interface RuleSpaceMergeConflict {
  code: string;
  kind: RuleSpaceMergeConflictKind;
  name: string;
  source: Rule | null;
  target: Rule | null;
  chosen: 'source' | 'target';
}
