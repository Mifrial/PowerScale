import type { ThemeCacheTheme } from '@/modules/Core/UI/Dto/Theme/ThemeCacheTheme';

/** Запись кэша темы: активная тема, ранний фон, снимок тем и состояние страниц. */
export interface ThemeCacheEntry {
  compilerVersion: number;
  activeRef: string;
  background: string;
  /** Необязателен: записи шагов 2–4 без него остаются валидными. */
  themes?: ThemeCacheTheme[];
  /** Тема пользователя по умолчанию; null — явное «default нет». */
  defaultThemeRef?: string | null;
  /** Снимок назначений страниц: route.name -> themeRef. */
  pageThemes?: Record<string, string>;
}
