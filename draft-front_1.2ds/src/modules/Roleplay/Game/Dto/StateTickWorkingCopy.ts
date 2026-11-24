import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { StateFieldPlan } from '@/modules/Roleplay/Character/Dto/State/StateFieldPlan';
import type { StateFields } from '@/modules/Roleplay/Character/Dto/State/StateFields';

/** Мутируемая рабочая копия тикового прохода. */
export interface StateTickWorkingCopy {
  version: CharacterVersion;
  fields: StateFields;
  plan: StateFieldPlan;
}
