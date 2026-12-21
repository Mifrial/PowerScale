import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

/** Данные создания пользовательской темы. */
export interface NewUserTheme {
  title: string;
  seeds: ThemeSeeds;
}
