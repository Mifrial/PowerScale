import type { SeedField } from '@/modules/Core/UI/Enum/Theme/SeedField';

/** Одно изменение seed при авто-подстройке: поле и значения до/после. */
export interface ThemeSeedAdjustment {
  field: SeedField;
  from: string;
  to: string;
}
