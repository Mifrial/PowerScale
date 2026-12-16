import type { OverrideValue } from '@/modules/Cards/CardSet/Dto/OverrideValue';

export interface CardTableOverrideInput {
  field: string;
  value: OverrideValue;
  until: string;
}
