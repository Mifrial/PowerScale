import type { ThemeDefinition } from 'vuetify';
import { COMPILER_VERSION } from '@/modules/Core/UI/Constant/Theme/Compiler/COMPILER_VERSION';
import { BUILTIN_PAGE_THEME_DEFAULTS } from '@/modules/Core/UI/Constant/Theme/Page/BUILTIN_PAGE_THEME_DEFAULTS';
import { PAGE_KEY_PATTERN } from '@/modules/Core/UI/Constant/Theme/Page/PAGE_KEY_PATTERN';
import { GLOBAL_DEFAULT_THEME_REF } from '@/modules/Core/UI/Constant/Theme/Registry/GLOBAL_DEFAULT_THEME_REF';
import { THEME_PREVIEW_REF } from '@/modules/Core/UI/Constant/Theme/Registry/THEME_PREVIEW_REF';
import type { AppTheme } from '@/modules/Core/UI/Dto/Theme/AppTheme';
import type { CompiledTheme } from '@/modules/Core/UI/Dto/Theme/CompiledTheme';
import type { ThemePageState } from '@/modules/Core/UI/Dto/Theme/ThemePageState';
import type { ThemeResolutionSources } from '@/modules/Core/UI/Dto/Theme/ThemeResolutionSources';
import type { ThemeStorageScope } from '@/modules/Core/UI/Enum/Theme/ThemeStorageScope';
import type { ThemeApplyPort } from '@/modules/Core/UI/Interface/Theme/ThemeApplyPort';
import type { ThemeStoragePort } from '@/modules/Core/UI/Interface/Theme/ThemeStoragePort';
import type { ThemeCompiler } from '@/modules/Core/UI/Service/Theme/ThemeCompiler';
import type { ThemeRegistry } from '@/modules/Core/UI/Service/Theme/ThemeRegistry';
import type { ThemeResolver } from '@/modules/Core/UI/Service/Theme/ThemeResolver';

/**
 * Оркестратор темы: нормализация ref, компиляция с кэшем, слияние с базовой
 * темой Vuetify, применение, сохранение в кэш и разрешение темы страницы.
 */
export class ThemeManager {
  private readonly compiledThemes = new Map<string, ThemeDefinition>();
  private readonly registeredCompiled = new Map<string, ThemeDefinition>();

  constructor(
    private readonly registry: ThemeRegistry,
    private readonly storage: ThemeStoragePort,
    private readonly compiler: ThemeCompiler,
    private readonly resolver: ThemeResolver,
  ) {}

  listThemes(): readonly AppTheme[] {
    return this.registry.list();
  }

  getBuiltInDefinitions(): Record<string, ThemeDefinition> {
    const definitions: Record<string, ThemeDefinition> = {};
    for (const appTheme of this.registry.list()) {
      if (appTheme.builtIn) {
        definitions[appTheme.ref] = this.getDefinition(appTheme.ref);
      }
    }

    return definitions;
  }

  getDefinition(ref: string): ThemeDefinition {
    const normalized = this.normalizeRef(ref);
    const cached = this.compiledThemes.get(normalized);
    if (cached) {
      return cached;
    }
    const appTheme = this.registry.get(normalized);
    if (!appTheme) {
      throw new Error(`Тема «${normalized}» не найдена в реестре`);
    }
    const compiled: ThemeDefinition = this.compiler.compile(appTheme.seeds);
    this.compiledThemes.set(normalized, compiled);

    return compiled;
  }

  applyTheme(theme: ThemeApplyPort, ref: string): void {
    const normalized = this.normalizeRef(ref);
    let effectiveRef = normalized;
    try {
      this.ensureRegistered(theme, normalized);
    } catch (error) {
      if (this.registry.get(normalized)?.builtIn) {
        throw error;
      }
      console.error(`Не удалось применить тему «${normalized}», откат к «${GLOBAL_DEFAULT_THEME_REF}»`, error);
      effectiveRef = GLOBAL_DEFAULT_THEME_REF;
      this.ensureRegistered(theme, effectiveRef);
    }
    if (theme.name.value !== effectiveRef) {
      theme.change(effectiveRef);
    }
  }

  /**
   * Регистрирует скомпилированный черновик как `theme-preview` для локального
   * провайдера: текущая тема приложения, реестр и кэш не меняются.
   */
  applyPreview(theme: ThemeApplyPort, compiled: CompiledTheme): void {
    const baseName = compiled.dark ? 'dark' : 'light';
    const base = theme.themes.value[baseName];
    if (!base) {
      throw new Error(`Нет базовой темы «${baseName}» для предпросмотра`);
    }
    const merged = this.mergeWithBase(base, {
      dark: compiled.dark,
      colors: compiled.colors,
      variables: compiled.variables,
    });
    theme.themes.value = { ...theme.themes.value, [THEME_PREVIEW_REF]: merged };
  }

  /** Удаляет только локальный `theme-preview`; текущую тему не меняет. */
  clearPreview(theme: ThemeApplyPort): void {
    if (!(THEME_PREVIEW_REF in theme.themes.value)) {
      return;
    }
    const themes = { ...theme.themes.value };
    delete themes[THEME_PREVIEW_REF];
    theme.themes.value = themes;
  }

  selectTheme(theme: ThemeApplyPort, ref: string, scope?: ThemeStorageScope): void {
    this.applyTheme(theme, ref);
    const activeRef = this.normalizeRef(theme.name.value);
    const background = this.getDefinition(activeRef).colors?.background ?? '';
    const targetScope = scope ?? this.storage.readLastActiveScope();
    const previous = this.storage.read(targetScope);
    this.storage.write(targetScope, {
      compilerVersion: COMPILER_VERSION,
      activeRef,
      background,
      ...(previous?.themes === undefined ? {} : { themes: previous.themes }),
      ...(previous?.defaultThemeRef === undefined ? {} : { defaultThemeRef: previous.defaultThemeRef }),
      ...(previous?.pageThemes === undefined ? {} : { pageThemes: previous.pageThemes }),
    });
    this.storage.writeLastActiveScope(targetScope);
  }

  applyInitial(theme: ThemeApplyPort): void {
    const scope = this.storage.readLastActiveScope();
    const cached = this.storage.read(scope);
    try {
      this.replaceUserThemes((cached?.themes ?? []).map((cachedTheme) => ({ ...cachedTheme, builtIn: false })));
    } catch (error) {
      console.error(`Не удалось зарегистрировать темы из кэша, откат к «${GLOBAL_DEFAULT_THEME_REF}»`, error);
      this.replaceUserThemes([]);
      this.applyTheme(theme, GLOBAL_DEFAULT_THEME_REF);

      return;
    }
    this.applyTheme(theme, cached?.activeRef ?? GLOBAL_DEFAULT_THEME_REF);
  }

  /**
   * Сбрасывает скомпилированные определения: один ref или весь пользовательский набор.
   */
  invalidate(ref?: string): void {
    if (ref !== undefined) {
      this.compiledThemes.delete(ref);
      this.registeredCompiled.delete(ref);

      return;
    }
    for (const cachedRef of [...this.compiledThemes.keys()]) {
      if (!this.registry.get(cachedRef)?.builtIn) {
        this.compiledThemes.delete(cachedRef);
      }
    }
    this.registeredCompiled.clear();
  }

  /**
   * Заменяет пользовательские темы реестра и инвалидирует их определения:
   * тот же user-<id> с новым seed не должен остаться в Vuetify старым.
   */
  replaceUserThemes(themes: readonly AppTheme[]): void {
    this.registry.replaceUserThemes(themes);
    this.invalidate();
  }

  /**
   * Применяет тему маршрута: источники берутся из состояния аккаунта или кэша,
   * встроенные дефолты страниц и глобальный дефолт добавляет сам менеджер.
   */
  applyForRoute(theme: ThemeApplyPort, routeName?: string, pageState?: ThemePageState): void {
    const cached = pageState === undefined ? this.storage.read(this.storage.readLastActiveScope()) : null;
    const defaultThemeRef =
      pageState !== undefined
        ? pageState.defaultThemeRef
        : cached?.defaultThemeRef !== undefined
          ? cached.defaultThemeRef
          : (cached?.activeRef ?? null);
    const sources: ThemeResolutionSources = {
      userPageThemes: this.sanitizePageThemes(pageState?.pageThemes ?? cached?.pageThemes ?? {}),
      userDefaultRef: defaultThemeRef !== null && this.registry.has(defaultThemeRef) ? defaultThemeRef : null,
      builtInPageDefaults: BUILTIN_PAGE_THEME_DEFAULTS,
      globalDefaultRef: GLOBAL_DEFAULT_THEME_REF,
    };
    this.applyTheme(theme, this.resolver.resolve(routeName, sources));
  }

  private sanitizePageThemes(pageThemes: Readonly<Record<string, string>>): Record<string, string> {
    const sanitized: Record<string, string> = {};
    for (const [pageKey, themeRef] of Object.entries(pageThemes)) {
      if (PAGE_KEY_PATTERN.test(pageKey) && this.registry.has(themeRef)) {
        sanitized[pageKey] = themeRef;
      }
    }

    return sanitized;
  }

  private normalizeRef(ref: string): string {
    return this.registry.has(ref) ? ref : GLOBAL_DEFAULT_THEME_REF;
  }

  private ensureRegistered(theme: ThemeApplyPort, ref: string): void {
    const definition = this.getDefinition(ref);
    const isBuiltIn = this.registry.get(ref)?.builtIn === true;
    if (theme.themes.value[ref] && (isBuiltIn || this.registeredCompiled.get(ref) === definition)) {
      return;
    }
    const baseName = definition.dark ? 'dark' : 'light';
    const base = theme.themes.value[baseName];
    if (!base) {
      throw new Error(`Нет базовой темы «${baseName}» для слияния темы «${ref}»`);
    }
    theme.themes.value = { ...theme.themes.value, [ref]: this.mergeWithBase(base, definition) };
    if (!isBuiltIn) {
      this.registeredCompiled.set(ref, definition);
    }
  }

  private mergeWithBase(base: ThemeDefinition, definition: ThemeDefinition): ThemeDefinition {
    return {
      ...base,
      ...definition,
      dark: definition.dark ?? base.dark,
      colors: { ...(base.colors ?? {}), ...(definition.colors ?? {}) },
      variables: { ...(base.variables ?? {}), ...(definition.variables ?? {}) },
    };
  }
}
