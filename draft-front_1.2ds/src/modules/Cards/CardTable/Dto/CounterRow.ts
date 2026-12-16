import type { CounterTargetType } from '@/modules/Cards/CardTable/Enum/CounterTargetType';

export interface CounterRow {
  tableId: number;
  targetType: CounterTargetType;
  targetId: number;
  type: string;
  count: number;
}
