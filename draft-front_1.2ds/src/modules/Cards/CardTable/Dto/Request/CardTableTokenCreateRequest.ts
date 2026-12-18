import type { CardTableOverrideInput } from '@/modules/Cards/CardTable/Dto/Request/CardTableOverrideInput';

export interface CardTableTokenCreateRequest {
  id: number;
  definitionId?: number | null;
  sourceInstanceId?: number | null;
  targetZoneId: number;
  overrides?: CardTableOverrideInput[];
  expectedVersion: number;
  seatId?: number | null;
}
