import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

export interface AppTheme {
  ref: string;
  title: string;
  builtIn: boolean;
  seeds: ThemeSeeds;
}
