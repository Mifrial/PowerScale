import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

/** Частичное обновление пользовательской темы: отсутствующее поле не меняется. */
export interface UserThemePatch {
  title?: string;
  seeds?: ThemeSeeds;
}
