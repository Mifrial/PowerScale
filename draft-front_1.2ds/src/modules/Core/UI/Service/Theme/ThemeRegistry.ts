import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';

const THEME_REF = /^[a-z0-9-]+$/;

/**
 * Реестр тем приложения: встроенные темы, пользовательские темы и резервы ref.
 */
export class ThemeRegistry {
  private readonly themes = new Map<string, AppTheme>();

  constructor(
    builtIns: readonly AppTheme[],
    private readonly reservedRefs: readonly string[],
  ) {
    for (const theme of builtIns) {
      this.registerBuiltIn(theme);
    }
  }

  register(theme: AppTheme): void {
    this.assertRefFormat(theme.ref);
    if (!theme.builtIn && this.reservedRefs.includes(theme.ref)) {
      throw new Error(`ref «${theme.ref}» зарезервирован`);
    }
    this.assertUnique(theme.ref);
    this.themes.set(theme.ref, theme);
  }

  remove(ref: string): boolean {
    if (this.themes.get(ref)?.builtIn) {
      return false;
    }

    return this.themes.delete(ref);
  }

  /**
   * Заменяет набор пользовательских тем; встроенные остаются как есть.
   */
  replaceUserThemes(themes: readonly AppTheme[]): void {
    const refs = new Set<string>();
    for (const theme of themes) {
      if (theme.builtIn) {
        throw new Error(`Тема «${theme.ref}» встроенная: замена пользовательских тем её не принимает`);
      }
      this.assertRefFormat(theme.ref);
      if (refs.has(theme.ref)) {
        throw new Error(`Тема «${theme.ref}» передана дважды`);
      }
      if (this.reservedRefs.includes(theme.ref) || this.themes.get(theme.ref)?.builtIn) {
        throw new Error(`ref «${theme.ref}» занят встроенной темой или зарезервирован`);
      }
      refs.add(theme.ref);
    }
    for (const [ref, theme] of [...this.themes]) {
      if (!theme.builtIn) {
        this.themes.delete(ref);
      }
    }
    for (const theme of themes) {
      this.register(theme);
    }
  }

  has(ref: string): boolean {
    return this.themes.has(ref);
  }

  get(ref: string): AppTheme | undefined {
    return this.themes.get(ref);
  }

  list(): readonly AppTheme[] {
    return [...this.themes.values()];
  }

  private registerBuiltIn(theme: AppTheme): void {
    this.assertRefFormat(theme.ref);
    this.assertUnique(theme.ref);
    this.themes.set(theme.ref, theme);
  }

  private assertRefFormat(ref: string): void {
    if (!THEME_REF.test(ref)) {
      throw new Error(`ref «${ref}» не соответствует формату [a-z0-9-]+`);
    }
  }

  private assertUnique(ref: string): void {
    if (this.themes.has(ref)) {
      throw new Error(`Тема «${ref}» уже зарегистрирована`);
    }
  }
}
