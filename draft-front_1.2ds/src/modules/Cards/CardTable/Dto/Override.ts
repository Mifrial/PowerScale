import type { OverrideValue } from '@/modules/Cards/CardSet/Dto/OverrideValue';

export interface Override {
  field: string;
  value: OverrideValue;
  until: string;
}
