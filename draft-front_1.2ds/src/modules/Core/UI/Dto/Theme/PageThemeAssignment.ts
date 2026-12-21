/**
 * Назначение темы странице для списка профиля: явное переопределение
 * и/или встроенный дефолт страницы.
 */
export interface PageThemeAssignment {
  pageKey: string;
  pageTitle: string;
  themeRef: string | null;
  builtInThemeRef: string | null;
}
