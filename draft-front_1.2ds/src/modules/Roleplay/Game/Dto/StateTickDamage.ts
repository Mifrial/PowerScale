import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Сработавший периодический урон: цель, сумма, тип и подпись строки. */
export interface StateTickDamage {
  stateRuleCode: string;
  amount: DimensionalNumberValue;
  damageTypeCode: string;
  label: string;
}
