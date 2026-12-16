import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { SenseStatus } from '@/modules/Roleplay/Rule/Enum/SenseStatus';
import type { SenseCoverage } from '@/modules/Roleplay/Rule/Dto/SenseCoverage';
import type { SenseReveal } from '@/modules/Roleplay/Rule/Enum/SenseReveal';

/**
 * Спека чувства (type='sense'): базовое состояние чувства персонажа.
 * Модификаторы добавляются через гранты `sense_modify` и хранятся в экземпляре персонажа.
 */
export interface SenseSpec {
  type: 'sense';
  status: SenseStatus;
  radius: DimensionalNumberValue;
  /** Есть у каждого персонажа. Остальные чувства появляются только из гранта sense_modify. */
  auto_add: boolean;
  /** Что чувство раскрывает в тумане боя. Нет поля у старых ревизий. */
  reveals?: SenseReveal[];
  /** Форма области чувства; без поля — круговая. */
  coverage?: SenseCoverage;
}
