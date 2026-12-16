import type { OverrideValue } from '@/modules/Cards/CardSet/Dto/OverrideValue';

export interface OverrideRow {
  instanceId: number;
  field: string;
  value: OverrideValue;
  until: string;
}
