import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { THEME_ACCOUNT_LIMITS } from '@/modules/Core/UI/Constant/Theme/Account/THEME_ACCOUNT_LIMITS';
import { PAGE_KEY_PATTERN } from '@/modules/Core/UI/Constant/Theme/Page/PAGE_KEY_PATTERN';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import type { ThemeAccountState } from '@/modules/Core/UI/Dto/Theme/ThemeAccountState';
import type { ThemeCacheTheme } from '@/modules/Core/UI/Dto/Theme/ThemeCacheTheme';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import type { ThemeSeedsValidator } from '@/modules/Core/UI/Service/Theme/ThemeSeedsValidator';

const BUILTIN_REFS = new Set(BUILTIN_THEMES.map((theme) => theme.ref));

/**
 * Нормализует JSON бэкенда тем в DTO аккаунта и представления реестра/кэша:
 * одна битая тема не ломает весь аккаунт.
 */
export class ThemeAccountMapper {
  constructor(private readonly seedsValidator: ThemeSeedsValidator) {}

  normalizeState(value: unknown): ThemeAccountState {
    if (!this.isPlainObject(value)) {
      throw new ThemeApiError('THEME_INVALID', 'state: ожидается объект');
    }
    if (!Array.isArray(value.themes)) {
      throw new ThemeApiError('THEME_INVALID', 'state.themes: ожидается массив');
    }
    const themes: UserTheme[] = [];
    const knownRefs = new Set<string>();
    for (const item of value.themes) {
      try {
        const theme = this.normalizeTheme(item);
        if (knownRefs.has(theme.ref)) {
          console.error(`Тема «${theme.ref}» дублируется в ответе, запись пропущена`);
          continue;
        }
        knownRefs.add(theme.ref);
        themes.push(theme);
      } catch (error) {
        console.error('Невалидная тема аккаунта пропущена', error);
      }
    }

    return {
      themes,
      defaultThemeRef: this.normalizeDefaultRef(value.defaultThemeRef, knownRefs),
      pageThemes: this.normalizePageThemes(value.pageThemes, knownRefs),
    };
  }

  normalizeTheme(value: unknown): UserTheme {
    if (!this.isPlainObject(value)) {
      throw new ThemeApiError('THEME_INVALID', 'theme: ожидается объект');
    }
    const id = value.id;
    if (typeof id !== 'number' || !Number.isInteger(id) || id <= 0) {
      throw new ThemeApiError('THEME_INVALID', 'theme.id: ожидается положительный int');
    }
    const canonicalRef = `user-${id}`;
    if (value.ref !== canonicalRef) {
      console.warn(`theme.ref «${String(value.ref)}» не совпадает с id, использован «${canonicalRef}»`);
    }
    const title = value.title;
    if (typeof title !== 'string' || [...title].length < 1 || [...title].length > THEME_ACCOUNT_LIMITS.titleMaxLength) {
      throw new ThemeApiError('THEME_INVALID', 'theme.title: ожидается строка 1..255');
    }

    return {
      id,
      ref: canonicalRef,
      title,
      seeds: this.seedsValidator.validate(value.seeds),
      createdAt: this.requireUnixTime('createdAt', value.createdAt),
      updatedAt: this.requireUnixTime('updatedAt', value.updatedAt),
    };
  }

  toAppTheme(theme: UserTheme): AppTheme {
    return { ref: theme.ref, title: theme.title, builtIn: false, seeds: theme.seeds };
  }

  toCacheTheme(theme: UserTheme): ThemeCacheTheme {
    return { ref: theme.ref, title: theme.title, seeds: theme.seeds };
  }

  private normalizeDefaultRef(value: unknown, knownRefs: ReadonlySet<string>): string | null {
    if (value === null) {
      return null;
    }
    if (typeof value === 'string' && (BUILTIN_REFS.has(value) || knownRefs.has(value))) {
      return value;
    }
    console.warn(`defaultThemeRef «${String(value)}» неизвестен, сброшен`);

    return null;
  }

  private normalizePageThemes(value: unknown, knownRefs: ReadonlySet<string>): Record<string, string> {
    if (!this.isPlainObject(value)) {
      console.warn('pageThemes: ожидался объект, карта сброшена');

      return {};
    }
    const pageThemes: Record<string, string> = {};
    for (const [pageKey, themeRef] of Object.entries(value)) {
      const isValidRef = typeof themeRef === 'string' && (BUILTIN_REFS.has(themeRef) || knownRefs.has(themeRef));
      if (!PAGE_KEY_PATTERN.test(pageKey) || !isValidRef) {
        console.warn(`pageThemes: запись «${pageKey}» пропущена`);

        continue;
      }
      pageThemes[pageKey] = themeRef;
    }

    return pageThemes;
  }

  private requireUnixTime(field: string, value: unknown): number {
    if (typeof value !== 'number' || !Number.isInteger(value) || value < 0) {
      throw new ThemeApiError('THEME_INVALID', `theme.${field}: ожидается unix-время числом`);
    }

    return value;
  }

  private isPlainObject(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
  }
}
