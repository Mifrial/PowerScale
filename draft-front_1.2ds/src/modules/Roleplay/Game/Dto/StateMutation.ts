import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Изменение строки состояния из тика: `putState`/`patchState`/`removeState`. */
export interface StateMutation {
  kind: 'putState' | 'patchState' | 'removeState';
  stateRuleCode?: string;
  id?: number;
  runtimeId?: string;
  value?: number | DimensionalNumberValue;
  parameters?: Record<string, unknown>;
  maim?: {
    permanent: boolean;
    healTotal?: number;
    healUnit?: 'days' | 'decades' | 'months' | 'years';
    lethal?: boolean;
    disfiguring?: boolean;
  };
}
