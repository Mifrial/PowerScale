import { beforeEach, describe, expect, it } from 'vitest';
import { BUILTIN_PAGE_THEME_DEFAULTS } from '@/modules/Core/UI/Constant/Theme/Page/BUILTIN_PAGE_THEME_DEFAULTS';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { GLOBAL_DEFAULT_THEME_REF } from '@/modules/Core/UI/Constant/Theme/Registry/GLOBAL_DEFAULT_THEME_REF';
import type { ThemeResolutionSources } from '@/modules/Core/UI/Dto/Theme/ThemeResolutionSources';
import { pageThemeRegistry } from '@/modules/Core/UI/Service/Instance/pageThemeRegistry';
import { ThemeResolver } from '@/modules/Core/UI/Service/Theme/ThemeResolver';
import { getPageRouteRecords } from '@/router/__tests__/pageRouteFixtures';

const resolver = new ThemeResolver();
const THEME_REFS = [...BUILTIN_THEMES.map((theme) => theme.ref), 'user-12'];

function registerFixture(): void {
  pageThemeRegistry.clear();
  pageThemeRegistry.register(getPageRouteRecords());
}

function sources(overrides: Partial<ThemeResolutionSources> = {}): ThemeResolutionSources {
  return {
    userPageThemes: {},
    userDefaultRef: null,
    builtInPageDefaults: BUILTIN_PAGE_THEME_DEFAULTS,
    globalDefaultRef: GLOBAL_DEFAULT_THEME_REF,
    ...overrides,
  };
}

registerFixture();
const PAGES = pageThemeRegistry.list().map((page) => page.key);

describe('матрица «страница × тема»', () => {
  beforeEach(() => {
    localStorage.clear();
    registerFixture();
  });

  it('матрица строится по фактическому реестру и не пуста', () => {
    expect(PAGES.length).toBeGreaterThan(80);
    expect(new Set(PAGES).size).toBe(PAGES.length);
  });

  describe.each(PAGES)('%s', (pageName) => {
    it.each(THEME_REFS)('явное переопределение «%s» побеждает default', (themeRef) => {
      const defaultRef = themeRef === 'gobus' ? 'shasui' : 'gobus';

      expect(
        resolver.resolve(pageName, sources({ userPageThemes: { [pageName]: themeRef }, userDefaultRef: defaultRef })),
      ).toBe(themeRef);
    });

    it('без переопределения побеждает default', () => {
      expect(resolver.resolve(pageName, sources({ userDefaultRef: 'gobus' }))).toBe('gobus');
    });

    it('без default применяется встроенный дефолт страницы или глобальный', () => {
      expect(resolver.resolve(pageName, sources())).toBe(
        BUILTIN_PAGE_THEME_DEFAULTS[pageName] ?? GLOBAL_DEFAULT_THEME_REF,
      );
    });
  });

  describe('CardTable', () => {
    it('без default и переопределения получает orkhan', () => {
      expect(resolver.resolve('CardTable', sources())).toBe('orkhan');
    });

    it('default пользователя сильнее orkhan', () => {
      expect(resolver.resolve('CardTable', sources({ userDefaultRef: 'gobus' }))).toBe('gobus');
    });

    it('сброс переопределения возвращает к default, без default — к orkhan', () => {
      expect(resolver.resolve('CardTable', sources({ userPageThemes: {}, userDefaultRef: 'gobus' }))).toBe('gobus');
      expect(resolver.resolve('CardTable', sources({ userPageThemes: {} }))).toBe('orkhan');
    });
  });

  describe('краевые случаи', () => {
    it('routeName === undefined пропускает уровни 1 и 3', () => {
      expect(
        resolver.resolve(undefined, sources({ userPageThemes: { CardTable: 'gobus' }, userDefaultRef: 'shasui' })),
      ).toBe('shasui');
      expect(resolver.resolve(undefined, sources({ userPageThemes: { CardTable: 'gobus' } }))).toBe(
        GLOBAL_DEFAULT_THEME_REF,
      );
    });

    it('пустые строки не назначение', () => {
      expect(resolver.resolve('Home', sources({ userPageThemes: { Home: '' }, userDefaultRef: 'gobus' }))).toBe(
        'gobus',
      );
    });
  });
});
