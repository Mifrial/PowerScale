import type { OverrideValue } from '@/modules/Cards/CardSet/Dto/OverrideValue';

export interface CardTableOverrideSetRequest {
  id: number;
  cardId: number;
  field: string;
  value: OverrideValue;
  until: string;
  expectedVersion: number;
  seatId?: number | null;
}
