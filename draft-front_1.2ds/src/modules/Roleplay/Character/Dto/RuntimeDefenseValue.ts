import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Временный слой защиты от поддерживаемого заклинания (`sheet.runtimeDefense`). */
export interface RuntimeDefenseValue {
  sourceCode: string;
  value: DimensionalNumberValue;
  /** Предмет, чьи слоты защиты усиливаются; нет — отдельный слой. */
  targetItemCode?: string;
}
