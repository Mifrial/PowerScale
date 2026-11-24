import { formulaEvaluationService, stateEffectiveFieldsService } from '@/modules/Roleplay/Character/init';
import { StateTickMathService } from '@/modules/Roleplay/Game/Service/StateTickMathService';
import { stateTickGraphService } from '@/modules/Roleplay/Rule/init';

export const stateTickMathService = new StateTickMathService(
  stateEffectiveFieldsService,
  formulaEvaluationService,
  stateTickGraphService,
);
