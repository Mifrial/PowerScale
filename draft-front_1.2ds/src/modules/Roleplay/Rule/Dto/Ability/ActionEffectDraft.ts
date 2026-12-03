import type { ActionEffect } from '@/modules/Roleplay/Rule/Dto/Ability/ActionEffect';

/** Черновик эффекта действия: карты параметров редактируются построчно. */
export interface ActionEffectDraft {
  effect: ActionEffect;
  parameterRows: { key: string; value: string }[];
  choiceRows: { key: string; value: string }[];
}
