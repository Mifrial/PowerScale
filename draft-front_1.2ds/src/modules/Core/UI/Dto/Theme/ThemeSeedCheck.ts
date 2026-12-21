import type { CompiledTheme } from '@/modules/Core/UI/Dto/Theme/CompiledTheme';
import type { ThemePalette } from '@/modules/Core/UI/Dto/Theme/ThemePalette';
import type { ThemeSeedIssue } from '@/modules/Core/UI/Dto/Theme/ThemeSeedIssue';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

/** Результат проверки seed: диагностика и палитра, если компилятор её собрал. */
export interface ThemeSeedCheck {
  seeds: ThemeSeeds;
  compiled: CompiledTheme | null;
  palette: ThemePalette | null;
  issues: ThemeSeedIssue[];
}
