import { COMPILER_VERSION } from '@/modules/Core/UI/Constant/Theme/Compiler/COMPILER_VERSION';
import { THEME_ACCOUNT_LIMITS } from '@/modules/Core/UI/Constant/Theme/Account/THEME_ACCOUNT_LIMITS';
import { PAGE_KEY_PATTERN } from '@/modules/Core/UI/Constant/Theme/Page/PAGE_KEY_PATTERN';
import { RESERVED_THEME_REFS } from '@/modules/Core/UI/Constant/Theme/Registry/RESERVED_THEME_REFS';
import { THEME_STORAGE_KEYS } from '@/modules/Core/UI/Constant/Theme/Storage/THEME_STORAGE_KEYS';
import type { ThemeCacheEntry } from '@/modules/Core/UI/Dto/Theme/ThemeCacheEntry';
import type { ThemeCacheTheme } from '@/modules/Core/UI/Dto/Theme/ThemeCacheTheme';
import type { ThemeStorageScope } from '@/modules/Core/UI/Enum/Theme/ThemeStorageScope';
import type { ThemeStoragePort } from '@/modules/Core/UI/Interface/Theme/ThemeStoragePort';
import { ThemeSeedsValidator } from '@/modules/Core/UI/Service/Theme/ThemeSeedsValidator';

const THEME_REF = /^[a-z0-9-]+$/;
const HEX_COLOR = /^#[0-9a-fA-F]{6}$/;
const USER_SCOPE = /^user-\d+$/;
const USER_THEME_REF = /^user-\d+$/;
const CACHE_THEME_KEYS = ['ref', 'title', 'seeds'];
const GUEST_SCOPE = 'guest';
const RESERVED_REF = 'system';

/**
 * localStorage-порт кэша темы: гость и пользователь хранятся раздельно,
 * битые записи и недоступное хранилище не ломают приложение.
 */
export class ThemeStorage implements ThemeStoragePort {
  private readonly seedsValidator = new ThemeSeedsValidator();

  read(scope: ThemeStorageScope): ThemeCacheEntry | null {
    if (!this.isScope(scope)) {
      return null;
    }
    const raw = this.readItem(this.scopeKey(scope));
    if (!raw) {
      return null;
    }

    return this.parseEntry(raw);
  }

  write(scope: ThemeStorageScope, entry: ThemeCacheEntry): void {
    if (!this.isScope(scope) || !this.isEntry(entry) || entry.compilerVersion !== COMPILER_VERSION) {
      return;
    }
    this.writeItem(
      this.scopeKey(scope),
      JSON.stringify({
        compilerVersion: entry.compilerVersion,
        activeRef: entry.activeRef,
        background: entry.background.toLowerCase(),
        ...(entry.themes === undefined ? {} : { themes: entry.themes }),
        ...(entry.defaultThemeRef === undefined ? {} : { defaultThemeRef: entry.defaultThemeRef }),
        ...(entry.pageThemes === undefined ? {} : { pageThemes: entry.pageThemes }),
      }),
    );
  }

  clear(scope: ThemeStorageScope): void {
    if (!this.isScope(scope)) {
      return;
    }
    this.removeItem(this.scopeKey(scope));
  }

  readLastActiveScope(): ThemeStorageScope {
    const raw = this.readItem(THEME_STORAGE_KEYS.lastActive);

    return raw && this.isScope(raw) ? raw : GUEST_SCOPE;
  }

  writeLastActiveScope(scope: ThemeStorageScope): void {
    this.writeItem(THEME_STORAGE_KEYS.lastActive, this.isScope(scope) ? scope : GUEST_SCOPE);
  }

  private scopeKey(scope: ThemeStorageScope): string {
    return `${THEME_STORAGE_KEYS.scopePrefix}${scope}`;
  }

  private isScope(value: string): value is ThemeStorageScope {
    return value === GUEST_SCOPE || USER_SCOPE.test(value);
  }

  private parseEntry(raw: string): ThemeCacheEntry | null {
    let parsed: unknown;
    try {
      parsed = JSON.parse(raw);
    } catch {
      return null;
    }
    if (!this.isEntry(parsed) || parsed.compilerVersion !== COMPILER_VERSION) {
      return null;
    }

    return {
      compilerVersion: parsed.compilerVersion,
      activeRef: parsed.activeRef,
      background: parsed.background.toLowerCase(),
      ...(parsed.themes === undefined ? {} : { themes: parsed.themes }),
      ...(parsed.defaultThemeRef === undefined ? {} : { defaultThemeRef: parsed.defaultThemeRef }),
      ...(parsed.pageThemes === undefined ? {} : { pageThemes: parsed.pageThemes }),
    };
  }

  private isEntry(value: unknown): value is ThemeCacheEntry {
    if (!value || typeof value !== 'object') {
      return false;
    }
    const entry = value as Record<string, unknown>;

    return (
      typeof entry.compilerVersion === 'number' &&
      typeof entry.activeRef === 'string' &&
      THEME_REF.test(entry.activeRef) &&
      entry.activeRef !== RESERVED_REF &&
      typeof entry.background === 'string' &&
      HEX_COLOR.test(entry.background) &&
      this.isCacheThemes(entry.themes) &&
      this.isDefaultThemeRef(entry.defaultThemeRef) &&
      this.isPageThemes(entry.pageThemes)
    );
  }

  private isDefaultThemeRef(value: unknown): value is string | null | undefined {
    if (value === undefined || value === null) {
      return true;
    }

    return typeof value === 'string' && THEME_REF.test(value) && !RESERVED_THEME_REFS.includes(value);
  }

  private isPageThemes(value: unknown): value is Record<string, string> | undefined {
    if (value === undefined) {
      return true;
    }
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
      return false;
    }
    for (const [pageKey, themeRef] of Object.entries(value)) {
      if (
        !PAGE_KEY_PATTERN.test(pageKey) ||
        typeof themeRef !== 'string' ||
        !THEME_REF.test(themeRef) ||
        RESERVED_THEME_REFS.includes(themeRef)
      ) {
        return false;
      }
    }

    return true;
  }

  private isCacheThemes(value: unknown): value is ThemeCacheTheme[] | undefined {
    if (value === undefined) {
      return true;
    }
    if (!Array.isArray(value) || value.length > THEME_ACCOUNT_LIMITS.maxThemesPerUser) {
      return false;
    }
    const refs = new Set<string>();
    for (const item of value) {
      if (!this.isCacheTheme(item) || refs.has(item.ref)) {
        return false;
      }
      refs.add(item.ref);
    }

    return true;
  }

  private isCacheTheme(value: unknown): value is ThemeCacheTheme {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
      return false;
    }
    const theme = value as Record<string, unknown>;
    if (Object.keys(theme).some((key) => !CACHE_THEME_KEYS.includes(key))) {
      return false;
    }
    if (typeof theme.ref !== 'string' || !USER_THEME_REF.test(theme.ref)) {
      return false;
    }
    if (
      typeof theme.title !== 'string' ||
      [...theme.title].length < 1 ||
      [...theme.title].length > THEME_ACCOUNT_LIMITS.titleMaxLength
    ) {
      return false;
    }
    try {
      this.seedsValidator.validate(theme.seeds);
    } catch {
      return false;
    }

    return true;
  }

  private getStorage(): Storage | null {
    try {
      return typeof window === 'undefined' ? null : window.localStorage;
    } catch {
      return null;
    }
  }

  private readItem(key: string): string | null {
    try {
      return this.getStorage()?.getItem(key) ?? null;
    } catch {
      return null;
    }
  }

  private writeItem(key: string, value: string): void {
    try {
      this.getStorage()?.setItem(key, value);
    } catch {
      // Приватный режим или квота: кэш темы не критичен для работы приложения.
    }
  }

  private removeItem(key: string): void {
    try {
      this.getStorage()?.removeItem(key);
    } catch {
      // Приватный режим или квота: кэш темы не критичен для работы приложения.
    }
  }
}
