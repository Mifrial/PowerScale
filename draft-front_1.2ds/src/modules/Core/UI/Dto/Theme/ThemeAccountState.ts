import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';

/** Состояние тем аккаунта: пользовательские темы, default и карта страниц. */
export interface ThemeAccountState {
  themes: UserTheme[];
  defaultThemeRef: string | null;
  /** Ключ страницы (route.name) → ref темы. */
  pageThemes: Record<string, string>;
}
