import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { FormulaContext } from '@/modules/Roleplay/Character/Dto/FormulaContext';
import type { StateFields } from '@/modules/Roleplay/Character/Dto/State/StateFields';
import type { StateTickDamage } from '@/modules/Roleplay/Game/Dto/StateTickDamage';
import type { StateMutation } from '@/modules/Roleplay/Game/Dto/StateMutation';
import type { StateTickIncrease } from '@/modules/Roleplay/Game/Dto/StateTickIncrease';
import type { StateTickRoll } from '@/modules/Roleplay/Game/Dto/StateTickRoll';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/** Вход тикового прохода: рабочая копия листа, ревизия и формулы. */
export interface StateTickInput {
  version: CharacterVersion;
  rules: Rule[];
  context: FormulaContext;
  /** Проверка тика по трудности и рабочей проекции; null — карточки нет. */
  resolveCheck?:
    | ((
        checkCode: string,
        difficulty: number,
        fields: StateFields,
      ) => Omit<StateTickRoll, 'checkCode' | 'difficulty'> | null)
    | null;
  /** Периодический урон через боевой конвейер; возвращает обновлённую копию листа. */
  applyDamage?: ((damage: StateTickDamage, version: CharacterVersion) => CharacterVersion) | null;
  /** Побочная запись увечья по силе; вызывает бросок лечения. */
  maimSidecar?: ((strength: number) => StateMutation['maim'] | null) | null;
}

/** Итог тикового прохода. */
export interface StateTickResult {
  version: CharacterVersion;
  operations: StateMutation[];
  rolls: StateTickRoll[];
  increase: StateTickIncrease[];
  damage: StateTickDamage[];
}
