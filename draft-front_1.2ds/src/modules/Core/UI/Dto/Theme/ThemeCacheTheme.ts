import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

/** Снимок пользовательской темы в кэше: позволяет применить её до checkAuth. */
export interface ThemeCacheTheme {
  /** Канонический `user-<id>`. */
  ref: string;
  title: string;
  seeds: ThemeSeeds;
}
