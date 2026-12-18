import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';

export interface CardTableCounterRemoveRequest {
  id: number;
  targetType: CounterTargetType;
  targetId?: number | null;
  type: string;
  expectedVersion: number;
  seatId?: number | null;
}
