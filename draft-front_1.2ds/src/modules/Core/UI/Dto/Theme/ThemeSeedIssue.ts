import type { SeedField } from '@/modules/Core/UI/Enum/Theme/SeedField';
import type { ThemeSeedIssueCode } from '@/modules/Core/UI/Enum/Theme/ThemeSeedIssueCode';

/** Одна находка проверки seed: ошибка блокирует сохранение, предупреждение — нет. */
export interface ThemeSeedIssue {
  code: ThemeSeedIssueCode;
  severity: 'error' | 'warning';
  field: SeedField | null;
  message: string;
  pair?: string;
  actual?: number;
  required?: number;
}
