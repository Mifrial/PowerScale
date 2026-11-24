import type { StateFieldPlan } from '@/modules/Roleplay/Character/Dto/State/StateFieldPlan';
import type { StateFieldRow } from '@/modules/Roleplay/Character/Dto/State/StateFieldRow';
import type { StateFields } from '@/modules/Roleplay/Character/Dto/State/StateFields';
import type { StateFieldsInput } from '@/modules/Roleplay/Character/Dto/State/StateFieldsInput';

/** Проекция состояний для тикового прохода. */
export interface IStateTickFields {
  capture(input: StateFieldsInput): { fields: StateFields; plan: StateFieldPlan };
  reapply(input: StateFieldsInput, plan: StateFieldPlan): StateFields;
  rowsOf(fields: StateFields, code: string): StateFieldRow[];
  totals(fields: StateFields): Map<string, number>;
}
