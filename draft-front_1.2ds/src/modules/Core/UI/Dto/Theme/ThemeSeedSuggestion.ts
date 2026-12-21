import type { ThemeSeedAdjustment } from '@/modules/Core/UI/Dto/Theme/ThemeSeedAdjustment';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

/** Предложенный валидный seed и точный список его изменений от исходного. */
export interface ThemeSeedSuggestion {
  seeds: ThemeSeeds;
  adjustments: ThemeSeedAdjustment[];
}
