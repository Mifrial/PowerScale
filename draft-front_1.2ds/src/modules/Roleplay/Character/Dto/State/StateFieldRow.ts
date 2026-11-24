import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { StateFieldOperation } from '@/modules/Roleplay/Character/Dto/State/StateFieldOperation';
import type { StateDecay } from '@/modules/Roleplay/Rule/Dto/State/StateDecay';

/** Эффективная строка состояния в `stateFields`. */
export interface StateFieldRow {
  stateRuleCode: string;
  id?: number;
  runtime?: boolean;
  runtimeId?: string;
  sourceRuleCode?: string;
  boundSourceKey?: string;
  boundSustainId?: string;
  maim?: {
    permanent: boolean;
    healTotal?: number;
    healUnit?: 'days' | 'decades' | 'months' | 'years';
    lethal?: boolean;
    disfiguring?: boolean;
  };
  /** Строка синтезирована модификатором, а не хранится в листе. */
  derived?: boolean;
  /** Целое значение или размерное число (агрегат `sum`/`max` может быть размерным). */
  value?: number | DimensionalNumberValue;
  /** Период DOT с учётом `state_modify period`. */
  period?: number;
  /** База урона DOT с учётом `state_modify damage`. */
  damage?: number | DimensionalNumberValue;
  /** Цепочка `state_modify damage` для тика `state_add`. */
  damageModifiers?: StateFieldOperation[];
  /** Затухание строки с учётом `state_modify decay`. */
  decay?: StateDecay;
  /** Сырой срок жизни строки из `parameters.duration`. */
  duration?: number | null;
  parameters: Record<string, unknown>;
  suppressed?: boolean;
}
