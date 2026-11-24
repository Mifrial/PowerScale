import { FormulaEvaluationService } from '@/modules/Roleplay/Character/Service/FormulaEvaluationService';
import { StateEffectiveFieldsService } from '@/modules/Roleplay/Character/Service/StateEffectiveFieldsService';
import { StateFieldModifiersService } from '@/modules/Roleplay/Character/Service/StateFieldModifiersService';

export const stateEffectiveFieldsService = new StateEffectiveFieldsService(
  new FormulaEvaluationService(),
  new StateFieldModifiersService(),
);
