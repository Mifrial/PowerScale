import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createVuetify } from 'vuetify';
import { ref } from 'vue';
import type { Ref } from 'vue';
import type { ThemeDefinition } from 'vuetify';
import { COMPILER_VERSION } from '@/modules/Core/UI/Constant/Theme/Compiler/COMPILER_VERSION';
import { CONTRAST_THRESHOLDS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_THRESHOLDS';
import { THEME_COMPILER_CONFIG } from '@/modules/Core/UI/Constant/Theme/Compiler/THEME_COMPILER_CONFIG';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { GLOBAL_DEFAULT_THEME_REF } from '@/modules/Core/UI/Constant/Theme/Registry/GLOBAL_DEFAULT_THEME_REF';
import { RESERVED_THEME_REFS } from '@/modules/Core/UI/Constant/Theme/Registry/RESERVED_THEME_REFS';
import { THEME_PREVIEW_REF } from '@/modules/Core/UI/Constant/Theme/Registry/THEME_PREVIEW_REF';
import { THEME_STORAGE_KEYS } from '@/modules/Core/UI/Constant/Theme/Storage/THEME_STORAGE_KEYS';
import { SEMANTIC_TOKENS } from '@/modules/Core/UI/Constant/Theme/Token/SEMANTIC_TOKENS';
import type { ThemeCacheTheme } from '@/modules/Core/UI/Dto/Theme/ThemeCacheTheme';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { ThemeApplyPort } from '@/modules/Core/UI/Interface/Theme/ThemeApplyPort';
import { ColorMathService } from '@/modules/Core/UI/Service/Theme/ColorMathService';
import { ThemeCompiler } from '@/modules/Core/UI/Service/Theme/ThemeCompiler';
import { ThemeManager } from '@/modules/Core/UI/Service/Theme/ThemeManager';
import { ThemeRegistry } from '@/modules/Core/UI/Service/Theme/ThemeRegistry';
import { ThemeResolver } from '@/modules/Core/UI/Service/Theme/ThemeResolver';
import { ThemeStorage } from '@/modules/Core/UI/Service/Theme/ThemeStorage';
import { CANON_THEME_FIXTURES } from '@/modules/Core/UI/__tests__/Service/Theme/canonThemeFixtures';

interface ThemePortHarness {
  port: ThemeApplyPort;
  changes: string[];
  themes: Ref<Record<string, ThemeDefinition>>;
  name: Ref<string>;
}

const themeCompiler = new ThemeCompiler(new ColorMathService(), THEME_COMPILER_CONFIG, CONTRAST_THRESHOLDS);

// Служебные ключи, которые Vuetify добавляет к эффективной теме слиянием с базовой
// и автогенерацией on-* (канон §3.4).
const VUETIFY_EXTRA_COLOR_KEYS = [
  'surface-bright',
  'surface-light',
  'primary-darken-1',
  'secondary-darken-1',
  'on-surface-bright',
  'on-surface-light',
  'on-primary-darken-1',
  'on-secondary-darken-1',
  'on-surface-raised',
  'on-primary-hover',
  'on-border-strong',
  'on-border',
  'on-divider',
  'on-scrim',
  'on-scrollbar',
];

function seedsOf(ref: string): ThemeSeeds {
  const fixture = CANON_THEME_FIXTURES.find((item) => item.ref === ref);
  if (!fixture) {
    throw new Error(`Нет канонической фикстуры «${ref}»`);
  }

  return fixture.seeds;
}

function createThemePort(initialName = 'fairy'): ThemePortHarness {
  const name = ref(initialName);
  const themes = ref<Record<string, ThemeDefinition>>({
    light: {
      dark: false,
      colors: { background: '#FAFAFA', surface: '#FFFFFF', 'surface-light': '#EEEEEE', primary: '#1976D2' },
      variables: { 'high-emphasis-opacity': 0.87 },
    },
    dark: {
      dark: true,
      colors: { background: '#121212', surface: '#212121', primary: '#2196F3', 'surface-light': '#424242' },
      variables: { 'high-emphasis-opacity': 1 },
    },
  });
  const changes: string[] = [];
  const port: ThemeApplyPort = {
    name,
    themes,
    change: (themeName: string) => {
      changes.push(themeName);
      name.value = themeName;
    },
  };

  return { port, changes, themes, name };
}

function createManager(registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS)): ThemeManager {
  return new ThemeManager(registry, new ThemeStorage(), themeCompiler, new ThemeResolver());
}

function createVuetifyFor(manager: ThemeManager) {
  return createVuetify({
    theme: { defaultTheme: GLOBAL_DEFAULT_THEME_REF, themes: manager.getBuiltInDefinitions() },
  });
}

function registerUserTheme(
  registry: ThemeRegistry,
  ref: string,
  overrides: Partial<Record<string, unknown>> = {},
): void {
  registry.register({
    ref,
    title: ref,
    builtIn: false,
    seeds: {
      schemaVersion: 1,
      mode: 'light',
      primary: '#bd1577',
      surface: '#fdf2f8',
      ...overrides,
    },
  });
}

describe('ThemeManager', () => {
  beforeEach(() => {
    localStorage.clear();
  });

  afterEach(() => {
    localStorage.clear();
    vi.restoreAllMocks();
  });

  it('getBuiltInDefinitions отдаёт шесть встроенных тем в порядке канона', () => {
    const manager = createManager();
    expect(Object.keys(manager.getBuiltInDefinitions())).toEqual(CANON_THEME_FIXTURES.map((fixture) => fixture.ref));
  });

  describe('эффективная тема на реальном Vuetify', () => {
    it('регистрирует шесть встроенных тем плюс базовые light/dark', () => {
      const vuetify = createVuetifyFor(createManager());
      const refs = Object.keys(vuetify.theme.themes.value);
      expect(refs).toHaveLength(8);
      expect(refs).toEqual(
        expect.arrayContaining([...CANON_THEME_FIXTURES.map((fixture) => fixture.ref), 'light', 'dark']),
      );
    });

    describe.each(CANON_THEME_FIXTURES)('$ref', ({ ref: themeRef, seeds }) => {
      it('применяется с именем, dark-флагом, скомпилированными цветами и служебными ключами', () => {
        const manager = createManager();
        const vuetify = createVuetifyFor(manager);
        manager.applyTheme(vuetify.theme, themeRef);
        expect(vuetify.theme.name.value).toBe(themeRef);
        const effective = vuetify.theme.computedThemes.value[themeRef];
        expect(effective.dark).toBe(seeds.mode === 'dark');
        expect(effective.colors?.primary).toBe(themeCompiler.compile(seeds).colors.primary);
        expect(effective.colors?.['surface-light']).toBeDefined();
        expect(effective.variables?.['high-emphasis-opacity']).toBeDefined();
      });

      it('не содержит цветовых ключей вне канона и allowlist Vuetify', () => {
        const vuetify = createVuetifyFor(createManager());
        const effective = vuetify.theme.computedThemes.value[themeRef];
        const allowed = new Set<string>([...SEMANTIC_TOKENS, ...VUETIFY_EXTRA_COLOR_KEYS]);
        for (const key of Object.keys(effective.colors ?? {})) {
          expect(allowed.has(key), key).toBe(true);
        }
      });

      it('доставляет :root с border-opacity 1, 37 токенами и триплетами служебных переменных', () => {
        const manager = createManager();
        const vuetify = createVuetifyFor(manager);
        manager.applyTheme(vuetify.theme, themeRef);
        const styles = vuetify.theme.styles.value;
        const rootVariables = [...styles.matchAll(/:root \{([^}]*)\}/g)].map((match) => match[1]).join('\n');
        expect(rootVariables).toContain('--v-border-opacity: 1;');
        for (const token of Object.keys(themeCompiler.compile(seeds).colors)) {
          expect(rootVariables, token).toContain(`--v-theme-${token}:`);
        }
        expect(rootVariables).toMatch(/--v-border-color: \d+, \d+, \d+;/);
        expect(rootVariables).toMatch(/--v-shadow-color: \d+, \d+, \d+;/);
        expect(rootVariables).toMatch(/--v-focus-ring-color: \d+, \d+, \d+;/);
      });

      it('генерирует блок .v-theme--<ref> с тем же набором токенов и color-scheme', () => {
        const manager = createManager();
        const vuetify = createVuetifyFor(manager);
        manager.applyTheme(vuetify.theme, themeRef);
        const styles = vuetify.theme.styles.value;
        const block = styles.match(new RegExp(`\\.v-theme--${themeRef} \\{([^}]*)\\}`))?.[1] ?? '';
        expect(block).toContain(`color-scheme: ${seeds.mode === 'dark' ? 'dark' : 'normal'};`);
        for (const token of Object.keys(themeCompiler.compile(seeds).colors)) {
          expect(block, token).toContain(`--v-theme-${token}:`);
        }
      });
    });
  });

  it.each(['system', 'dark', 'light', 'unknown-theme'])(
    'неизвестный ref «%s» нормализуется в fairy и в change, и в кэше',
    (unknownRef) => {
      const manager = createManager();
      const { port, changes } = createThemePort('light');
      manager.selectTheme(port, unknownRef);
      expect(changes).toEqual(['fairy']);
      expect(new ThemeStorage().read('guest')?.activeRef).toBe('fairy');
    },
  );

  it('applyInitial применяет тему из кэша', () => {
    const storage = new ThemeStorage();
    storage.write('guest', { compilerVersion: COMPILER_VERSION, activeRef: 'gobus', background: '#f3e8cd' });
    storage.writeLastActiveScope('guest');
    const manager = createManager();
    const { port, changes } = createThemePort('fairy');
    manager.applyInitial(port);
    expect(changes).toEqual(['gobus']);
  });

  it('applyInitial читает scope последнего активного пользователя', () => {
    const storage = new ThemeStorage();
    storage.write('user-12', { compilerVersion: COMPILER_VERSION, activeRef: 'orkhan', background: '#0b0f17' });
    storage.writeLastActiveScope('user-12');
    const manager = createManager();
    const { port, changes } = createThemePort('fairy');
    manager.applyInitial(port);
    expect(changes).toEqual(['orkhan']);
  });

  it('неизвестный cached ref откатывается к fairy', () => {
    const storage = new ThemeStorage();
    storage.write('guest', { compilerVersion: COMPILER_VERSION, activeRef: 'user-99', background: '#fdf2f8' });
    const manager = createManager();
    const { port, changes } = createThemePort('gobus');
    manager.applyInitial(port);
    expect(changes).toEqual(['fairy']);
  });

  it('selectTheme меняет тему и пишет кэш с last-active', () => {
    const storage = new ThemeStorage();
    const manager = createManager();
    const { port, changes } = createThemePort('fairy');
    manager.selectTheme(port, 'gobus');
    expect(changes).toEqual(['gobus']);
    const cached = storage.read('guest');
    expect(cached?.compilerVersion).toBe(COMPILER_VERSION);
    expect(cached?.activeRef).toBe('gobus');
    expect(cached?.background).toBe(themeCompiler.compile(seedsOf('gobus')).colors.background);
    expect(storage.readLastActiveScope()).toBe('guest');
  });

  it('applyForRoute не сбрасывает DEV-выбор', () => {
    const manager = createManager();
    const { port, changes } = createThemePort('fairy');
    manager.selectTheme(port, 'orkhan');
    const changesAfterSelect = changes.length;
    manager.applyForRoute(port, 'AnyRoute');
    expect(changes).toHaveLength(changesAfterSelect);
    expect(port.name.value).toBe('orkhan');
  });

  it('повторное применение не вызывает change и не перезаписывает зарегистрированную тему', () => {
    const manager = createManager();
    const { port, changes, themes } = createThemePort('fairy');
    manager.applyTheme(port, 'fairy');
    const fairyDefinition = themes.value.fairy;
    manager.applyTheme(port, 'fairy');
    expect(changes).toEqual([]);
    expect(themes.value.fairy).toBe(fairyDefinition);
  });

  it('новая тема регистрируется со служебными ключами базовой light/dark', () => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    registerUserTheme(registry, 'user-12');
    const manager = createManager(registry);
    const { port, changes, themes } = createThemePort('fairy');
    manager.applyTheme(port, 'user-12');
    const definition = themes.value['user-12'];
    expect(changes).toEqual(['user-12']);
    expect(definition.colors?.primary).toBe('#bd1577');
    expect(definition.colors?.['surface-light']).toBe('#EEEEEE');
    expect(definition.variables?.['high-emphasis-opacity']).toBe(0.87);
  });

  it('новая тёмная тема регистрируется со служебными ключами базовой dark', () => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    registerUserTheme(registry, 'user-14', {
      mode: 'dark',
      primary: '#ff7ac8',
      surface: '#201320',
      secondary: '#b388ff',
    });
    const manager = createManager(registry);
    const { port, changes, themes } = createThemePort('fairy');
    manager.applyTheme(port, 'user-14');
    const definition = themes.value['user-14'];
    expect(changes).toEqual(['user-14']);
    expect(definition.dark).toBe(true);
    expect(definition.colors?.primary).toBe('#ff7ac8');
    expect(definition.colors?.['surface-light']).toBe('#424242');
    expect(definition.variables?.['high-emphasis-opacity']).toBe(1);
  });

  it('ошибка пользовательской темы логируется и откатывается к fairy', () => {
    const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
    registerUserTheme(registry, 'user-13', { primary: '#ffffff', surface: '#767676' });
    const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
    const manager = createManager(registry);
    const { port, changes } = createThemePort('light');
    manager.applyTheme(port, 'user-13');
    expect(consoleError).toHaveBeenCalled();
    expect(port.name.value).toBe('fairy');
    expect(changes).toEqual(['fairy']);
  });

  describe('инвалидация и замена пользовательских тем', () => {
    it('invalidate(ref) заставляет перекомпилировать ref', () => {
      const manager = createManager();
      const compile = vi.spyOn(themeCompiler, 'compile');
      manager.getDefinition('fairy');
      manager.getDefinition('fairy');
      expect(compile).toHaveBeenCalledTimes(1);

      manager.invalidate('fairy');
      manager.getDefinition('fairy');
      expect(compile).toHaveBeenCalledTimes(2);
    });

    it('invalidate() сбрасывает только пользовательские определения', () => {
      const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
      registerUserTheme(registry, 'user-12');
      const manager = createManager(registry);
      const compile = vi.spyOn(themeCompiler, 'compile');
      manager.getDefinition('fairy');
      manager.getDefinition('user-12');
      expect(compile).toHaveBeenCalledTimes(2);

      manager.invalidate();
      manager.getDefinition('fairy');
      manager.getDefinition('user-12');
      expect(compile).toHaveBeenCalledTimes(3);
    });

    it('replaceUserThemes перезаписывает определение того же user-<id> с новым seed', () => {
      const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
      registerUserTheme(registry, 'user-12');
      const manager = createManager(registry);
      const { port, themes } = createThemePort('fairy');
      manager.applyTheme(port, 'user-12');
      expect(themes.value['user-12']?.colors?.primary).toBe('#bd1577');

      manager.replaceUserThemes([
        {
          ref: 'user-12',
          title: 'Обновлённая',
          builtIn: false,
          seeds: { schemaVersion: 1, mode: 'light', primary: '#1565a8', surface: '#f2f8fd' },
        },
      ]);
      manager.applyTheme(port, 'user-12');
      expect(themes.value['user-12']?.colors?.primary).toBe('#1565a8');
    });
  });

  describe('кэш старта', () => {
    const CACHE_THEMES: ThemeCacheTheme[] = [
      {
        ref: 'user-12',
        title: 'Моя тема',
        seeds: { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' },
      },
    ];

    it('applyInitial применяет пользовательскую тему из themes кэша', () => {
      const storage = new ThemeStorage();
      storage.write('guest', {
        compilerVersion: COMPILER_VERSION,
        activeRef: 'user-12',
        background: '#fdf2f8',
        themes: CACHE_THEMES,
      });
      storage.writeLastActiveScope('guest');
      const manager = createManager();
      const { port, changes, themes } = createThemePort('fairy');
      manager.applyInitial(port);
      expect(changes).toEqual(['user-12']);
      expect(themes.value['user-12']).toBeDefined();
    });

    it('битый или дублирующий cached seed не роняет bootstrap', () => {
      localStorage.setItem(
        `${THEME_STORAGE_KEYS.scopePrefix}guest`,
        JSON.stringify({
          compilerVersion: COMPILER_VERSION,
          activeRef: 'user-12',
          background: '#fdf2f8',
          themes: [CACHE_THEMES[0], CACHE_THEMES[0]],
        }),
      );
      const manager = createManager();
      const { port, changes } = createThemePort('gobus');
      expect(() => manager.applyInitial(port)).not.toThrow();
      expect(changes).toEqual(['fairy']);
    });

    it('ошибка регистрации cached тем откатывает к fairy', () => {
      const storage = new ThemeStorage();
      storage.write('guest', {
        compilerVersion: COMPILER_VERSION,
        activeRef: 'user-12',
        background: '#fdf2f8',
        themes: CACHE_THEMES,
      });
      const registry = new ThemeRegistry(BUILTIN_THEMES, RESERVED_THEME_REFS);
      const manager = createManager(registry);
      vi.spyOn(registry, 'replaceUserThemes').mockImplementationOnce(() => {
        throw new Error('boom');
      });
      const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
      const { port, changes } = createThemePort('gobus');
      manager.applyInitial(port);
      expect(consoleError).toHaveBeenCalled();
      expect(changes).toEqual(['fairy']);
    });

    it('selectTheme сохраняет прежний снимок themes', () => {
      const storage = new ThemeStorage();
      storage.write('guest', {
        compilerVersion: COMPILER_VERSION,
        activeRef: 'user-12',
        background: '#fdf2f8',
        themes: CACHE_THEMES,
      });
      const manager = createManager();
      const { port } = createThemePort('fairy');
      manager.selectTheme(port, 'gobus');
      expect(storage.read('guest')?.themes).toEqual(CACHE_THEMES);
    });

    it('scope по умолчанию берётся из last-active', () => {
      const storage = new ThemeStorage();
      storage.writeLastActiveScope('user-12');
      const manager = createManager();
      const { port } = createThemePort('fairy');
      manager.selectTheme(port, 'gobus');
      expect(storage.read('user-12')?.activeRef).toBe('gobus');
      expect(storage.read('guest')).toBeNull();
    });

    it('явный scope переопределяет last-active', () => {
      const storage = new ThemeStorage();
      storage.writeLastActiveScope('user-12');
      const manager = createManager();
      const { port } = createThemePort('fairy');
      manager.selectTheme(port, 'gobus', 'guest');
      expect(storage.read('guest')?.activeRef).toBe('gobus');
      expect(storage.readLastActiveScope()).toBe('guest');
    });
  });

  describe('applyForRoute', () => {
    it('с pageState: переопределение страницы сильнее default', () => {
      const manager = createManager();
      const { port, changes } = createThemePort('fairy');
      manager.applyForRoute(port, 'Home', { pageThemes: { Home: 'gobus' }, defaultThemeRef: 'shasui' });
      expect(changes).toEqual(['gobus']);
    });

    it('с pageState: default сильнее встроенного дефолта CardTable', () => {
      const manager = createManager();
      const { port, changes } = createThemePort('fairy');
      manager.applyForRoute(port, 'CardTable', { pageThemes: {}, defaultThemeRef: 'gobus' });
      expect(changes).toEqual(['gobus']);
    });

    it('с pageState: без default и переопределения применяется встроенный orkhan', () => {
      const manager = createManager();
      const { port, changes } = createThemePort('fairy');
      manager.applyForRoute(port, 'CardTable', { pageThemes: {}, defaultThemeRef: null });
      expect(changes).toEqual(['orkhan']);
    });

    it('без pageState читает defaultThemeRef и pageThemes из кэша', () => {
      const storage = new ThemeStorage();
      storage.write('guest', {
        compilerVersion: COMPILER_VERSION,
        activeRef: 'fairy',
        background: '#fdf2f8',
        defaultThemeRef: 'shasui',
        pageThemes: { Home: 'gobus' },
      });
      const manager = createManager();
      const { port, changes } = createThemePort('fairy');
      manager.applyForRoute(port, 'Home');
      manager.applyForRoute(port, 'Other');
      expect(changes).toEqual(['gobus', 'shasui']);
    });

    it('legacy-кэш без defaultThemeRef использует activeRef', () => {
      const storage = new ThemeStorage();
      storage.write('guest', { compilerVersion: COMPILER_VERSION, activeRef: 'gobus', background: '#f3e8cd' });
      const manager = createManager();
      const { port, changes } = createThemePort('fairy');
      manager.applyForRoute(port, 'Other');
      expect(changes).toEqual(['gobus']);
    });

    it('аккаунтный кэш с defaultThemeRef: null не использует activeRef', () => {
      const storage = new ThemeStorage();
      storage.write('guest', {
        compilerVersion: COMPILER_VERSION,
        activeRef: 'orkhan',
        background: '#0b0f17',
        defaultThemeRef: null,
      });
      const manager = createManager();
      const { port, changes } = createThemePort('gobus');
      manager.applyForRoute(port, 'Other');
      expect(changes).toEqual(['fairy']);
    });

    it('неизвестные ref отбрасываются до резолва', () => {
      const manager = createManager();
      const { port, changes } = createThemePort('fairy');
      manager.applyForRoute(port, 'CardTable', {
        pageThemes: { CardTable: 'user-99' },
        defaultThemeRef: 'user-98',
      });
      expect(changes).toEqual(['orkhan']);
    });

    it('не меняет кэш', () => {
      const storage = new ThemeStorage();
      storage.write('user-12', {
        compilerVersion: COMPILER_VERSION,
        activeRef: 'gobus',
        background: '#f3e8cd',
        defaultThemeRef: 'shasui',
        pageThemes: { Home: 'orkhan' },
      });
      storage.writeLastActiveScope('user-12');
      const before = storage.read('user-12');
      const manager = createManager();
      const { port } = createThemePort('fairy');
      manager.applyForRoute(port, 'CardTable');
      expect(storage.read('user-12')).toEqual(before);
    });

    it('повторное применение не вызывает change', () => {
      const manager = createManager();
      const { port, changes } = createThemePort('fairy');
      const pageState = { pageThemes: { Home: 'gobus' }, defaultThemeRef: null };
      manager.applyForRoute(port, 'Home', pageState);
      manager.applyForRoute(port, 'Home', pageState);
      expect(changes).toEqual(['gobus']);
    });

    it('selectTheme сохраняет defaultThemeRef и pageThemes кэша', () => {
      const storage = new ThemeStorage();
      storage.write('guest', {
        compilerVersion: COMPILER_VERSION,
        activeRef: 'fairy',
        background: '#fdf2f8',
        defaultThemeRef: 'shasui',
        pageThemes: { Home: 'gobus' },
      });
      const manager = createManager();
      const { port } = createThemePort('fairy');
      manager.selectTheme(port, 'orkhan');
      const cached = storage.read('guest');
      expect(cached?.activeRef).toBe('orkhan');
      expect(cached?.defaultThemeRef).toBe('shasui');
      expect(cached?.pageThemes).toEqual({ Home: 'gobus' });
    });
  });

  describe('предпросмотр черновика', () => {
    it('applyPreview регистрирует merged-определение под theme-preview, не меняя текущую тему', () => {
      const storage = new ThemeStorage();
      const manager = createManager();
      const { port, changes, name, themes } = createThemePort('fairy');
      const compiled = themeCompiler.compile(seedsOf('gobus'));
      manager.applyPreview(port, compiled);
      const preview = themes.value[THEME_PREVIEW_REF];
      expect(preview.colors?.primary).toBe(compiled.colors.primary);
      expect(preview.colors?.['surface-light']).toBe('#EEEEEE');
      expect(preview.variables?.['high-emphasis-opacity']).toBe(0.87);
      expect(name.value).toBe('fairy');
      expect(changes).toEqual([]);
      expect(storage.read('guest')).toBeNull();
    });

    it('повторный applyPreview заменяет черновик', () => {
      const manager = createManager();
      const { port, themes } = createThemePort('fairy');
      manager.applyPreview(port, themeCompiler.compile(seedsOf('gobus')));
      const first = themes.value[THEME_PREVIEW_REF];
      manager.applyPreview(port, themeCompiler.compile(seedsOf('shasui')));
      expect(themes.value[THEME_PREVIEW_REF]).not.toBe(first);
      expect(themes.value[THEME_PREVIEW_REF].dark).toBe(true);
      expect(themes.value[THEME_PREVIEW_REF].colors?.primary).toBe(seedsOf('shasui').primary);
    });

    it('clearPreview удаляет только theme-preview', () => {
      const manager = createManager();
      const { port, changes, name, themes } = createThemePort('fairy');
      manager.applyPreview(port, themeCompiler.compile(seedsOf('gobus')));
      const withPreview = themes.value;
      manager.clearPreview(port);
      expect(THEME_PREVIEW_REF in themes.value).toBe(false);
      expect(themes.value.light).toBe(withPreview.light);
      expect(themes.value.dark).toBe(withPreview.dark);
      expect(name.value).toBe('fairy');
      expect(changes).toEqual([]);
    });

    it('clearPreview без черновика не пересоздаёт карту тем', () => {
      const manager = createManager();
      const { port, themes } = createThemePort('fairy');
      const before = themes.value;
      manager.clearPreview(port);
      expect(themes.value).toBe(before);
    });

    it('не оставляет половину записи, если базовой темы нет', () => {
      const manager = createManager();
      const themes = ref<Record<string, ThemeDefinition>>({});
      const port: ThemeApplyPort = { name: ref('fairy'), themes, change: vi.fn() };
      expect(() => manager.applyPreview(port, themeCompiler.compile(seedsOf('gobus')))).toThrow();
      expect(themes.value).toEqual({});
    });

    it('ref предпросмотра не пересекается с реестром и зарезервированными именами', () => {
      expect(THEME_PREVIEW_REF).toMatch(/^[a-z0-9-]+$/);
      expect(RESERVED_THEME_REFS).not.toContain(THEME_PREVIEW_REF);
      expect(THEME_PREVIEW_REF.startsWith('user-')).toBe(false);
      expect(CANON_THEME_FIXTURES.map((fixture) => fixture.ref)).not.toContain(THEME_PREVIEW_REF);
    });
  });
});
