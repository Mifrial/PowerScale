import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Диапазон роста расы: нижняя граница, среднее и верхняя граница. */
export interface RaceHeight {
  min: DimensionalNumberValue;
  avg: DimensionalNumberValue;
  max: DimensionalNumberValue;
}
