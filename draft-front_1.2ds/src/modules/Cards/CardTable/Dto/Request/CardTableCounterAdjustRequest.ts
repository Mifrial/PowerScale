import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';

export interface CardTableCounterAdjustRequest {
  id: number;
  targetType: CounterTargetType;
  targetId?: number | null;
  type: string;
  delta: number;
  expectedVersion: number;
  seatId?: number | null;
}
