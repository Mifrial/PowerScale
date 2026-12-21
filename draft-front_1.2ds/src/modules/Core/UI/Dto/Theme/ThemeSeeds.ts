import type { ThemeMode } from '@/modules/Core/UI/Enum/Theme/ThemeMode';

export interface ThemeSeeds {
  schemaVersion: number;
  mode: ThemeMode;
  primary: string;
  surface: string;
  secondary?: string;
  tint?: string;
}
