import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { ScalarFormula } from '@/modules/Roleplay/Rule/Dto/Ability/ScalarFormula';

/** Скалярная формула в контексте строки состояния. */
export interface IStateTickFormula {
  evaluateScalar(formula: ScalarFormula, context: FormulaContext): number;
}
