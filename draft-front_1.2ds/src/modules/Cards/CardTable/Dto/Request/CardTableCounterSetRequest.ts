import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';

export interface CardTableCounterSetRequest {
  id: number;
  targetType: CounterTargetType;
  targetId?: number | null;
  type: string;
  count: number;
  expectedVersion: number;
  seatId?: number | null;
}
