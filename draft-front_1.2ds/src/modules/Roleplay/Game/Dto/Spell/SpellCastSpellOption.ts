import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

export interface SpellCastSpellOption {
  ruleCode: string;
  name: string;
  requiredPower: DimensionalNumberValue | null;
  requiredControl: DimensionalNumberValue | null;
  /** Предмет-носитель записи заклинания; null — заклинание изучено. */
  recordSourceKey?: string;
}
