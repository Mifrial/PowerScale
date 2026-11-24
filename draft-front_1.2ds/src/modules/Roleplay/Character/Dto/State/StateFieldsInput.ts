import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/** Вход проекции `stateFields`: правила ревизии, лист и контекст формул. */
export interface StateFieldsInput {
  rules: Rule[];
  version: CharacterVersion;
  context: FormulaContext;
}
