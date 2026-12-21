/** Источники разрешения темы страницы из состояния аккаунта. */
export interface ThemePageState {
  pageThemes: Readonly<Record<string, string>>;
  defaultThemeRef: string | null;
}
