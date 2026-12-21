import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { COMPILER_VERSION } from '@/modules/Core/UI/Constant/Theme/Compiler/COMPILER_VERSION';
import { THEME_STORAGE_KEYS } from '@/modules/Core/UI/Constant/Theme/Storage/THEME_STORAGE_KEYS';
import type { ThemeCacheEntry } from '@/modules/Core/UI/Dto/Theme/ThemeCacheEntry';
import type { ThemeCacheTheme } from '@/modules/Core/UI/Dto/Theme/ThemeCacheTheme';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { ThemeStorageScope } from '@/modules/Core/UI/Enum/Theme/ThemeStorageScope';
import { ThemeStorage } from '@/modules/Core/UI/Service/Theme/ThemeStorage';

const ENTRY: ThemeCacheEntry = { compilerVersion: COMPILER_VERSION, activeRef: 'fairy', background: '#fdf2f8' };
const GUEST_KEY = `${THEME_STORAGE_KEYS.scopePrefix}guest`;
const SEEDS: ThemeSeeds = { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' };
const CACHE_THEME: ThemeCacheTheme = { ref: 'user-12', title: 'Моя тема', seeds: SEEDS };
const ENTRY_WITH_THEMES: ThemeCacheEntry = { ...ENTRY, activeRef: 'user-12', themes: [CACHE_THEME] };

describe('ThemeStorage', () => {
  const storage = new ThemeStorage();

  beforeEach(() => {
    localStorage.clear();
  });

  afterEach(() => {
    localStorage.clear();
    vi.restoreAllMocks();
  });

  it('делает round-trip guest и user-12 изолированно', () => {
    storage.write('guest', ENTRY);
    storage.write('user-12', { ...ENTRY, activeRef: 'gobus', background: '#F3E8CD' });
    expect(storage.read('guest')).toEqual(ENTRY);
    expect(storage.read('user-12')).toEqual({ ...ENTRY, activeRef: 'gobus', background: '#f3e8cd' });
  });

  it('clear удаляет только свой scope', () => {
    storage.write('guest', ENTRY);
    storage.write('user-12', ENTRY);
    storage.clear('guest');
    expect(storage.read('guest')).toBeNull();
    expect(storage.read('user-12')).toEqual(ENTRY);
  });

  it('битый JSON даёт null', () => {
    localStorage.setItem(GUEST_KEY, '{not json');
    expect(storage.read('guest')).toBeNull();
  });

  it('чужая compilerVersion игнорируется', () => {
    localStorage.setItem(GUEST_KEY, JSON.stringify({ ...ENTRY, compilerVersion: COMPILER_VERSION + 1 }));
    expect(storage.read('guest')).toBeNull();
  });

  it.each([
    { name: 'нет background', value: { compilerVersion: COMPILER_VERSION, activeRef: 'fairy' } },
    {
      name: 'activeRef с двоеточием',
      value: { compilerVersion: COMPILER_VERSION, activeRef: 'user:12', background: '#ffffff' },
    },
    {
      name: 'background не hex',
      value: { compilerVersion: COMPILER_VERSION, activeRef: 'fairy', background: 'pink' },
    },
    { name: 'compilerVersion строкой', value: { compilerVersion: '1', activeRef: 'fairy', background: '#ffffff' } },
    { name: 'null', value: null },
  ])('неверная форма ($name) даёт null', ({ value }) => {
    localStorage.setItem(GUEST_KEY, JSON.stringify(value));
    expect(storage.read('guest')).toBeNull();
  });

  it('activeRef system отвергается', () => {
    localStorage.setItem(GUEST_KEY, JSON.stringify({ ...ENTRY, activeRef: 'system' }));
    expect(storage.read('guest')).toBeNull();
  });

  it('неизвестный scope даёт null', () => {
    expect(storage.read('dark' as ThemeStorageScope)).toBeNull();
  });

  it('last-active делает round-trip, мусор и служебные refs сбрасываются в guest', () => {
    storage.writeLastActiveScope('user-12');
    expect(storage.readLastActiveScope()).toBe('user-12');
    for (const junk of ['system', 'light', 'dark', 'user:12', '', 'user-']) {
      localStorage.setItem(THEME_STORAGE_KEYS.lastActive, junk);
      expect(storage.readLastActiveScope()).toBe('guest');
    }
  });

  it('исключения storage не пробрасываются', () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('quota');
    });
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('quota');
    });
    expect(() => storage.write('guest', ENTRY)).not.toThrow();
    expect(storage.read('guest')).toBeNull();
    expect(storage.readLastActiveScope()).toBe('guest');
    expect(() => storage.clear('guest')).not.toThrow();
    expect(() => storage.writeLastActiveScope('guest')).not.toThrow();
  });

  describe('снимок пользовательских тем', () => {
    it('старая запись без themes остаётся валидной', () => {
      localStorage.setItem(GUEST_KEY, JSON.stringify(ENTRY));
      expect(storage.read('guest')).toEqual(ENTRY);
    });
    it('делает round-trip themes', () => {
      storage.write('guest', ENTRY_WITH_THEMES);
      expect(storage.read('guest')).toEqual(ENTRY_WITH_THEMES);
    });

    it('чужая compilerVersion отбрасывает запись с themes', () => {
      localStorage.setItem(GUEST_KEY, JSON.stringify({ ...ENTRY_WITH_THEMES, compilerVersion: COMPILER_VERSION + 1 }));
      expect(storage.read('guest')).toBeNull();
    });

    it('20 записей валидны, 21 — нет', () => {
      const twenty = Array.from({ length: 20 }, (_, index) => ({ ...CACHE_THEME, ref: `user-${index + 1}` }));
      storage.write('guest', { ...ENTRY, themes: twenty });
      expect(storage.read('guest')?.themes).toHaveLength(20);

      localStorage.setItem(
        GUEST_KEY,
        JSON.stringify({ ...ENTRY, themes: [...twenty, { ...CACHE_THEME, ref: 'user-30' }] }),
      );
      expect(storage.read('guest')).toBeNull();
    });

    it.each([
      { name: 'битый ref', themes: [{ ...CACHE_THEME, ref: 'user:12' }] },
      { name: 'чужой ref', themes: [{ ...CACHE_THEME, ref: 'fairy' }] },
      { name: 'пустой title', themes: [{ ...CACHE_THEME, title: '' }] },
      { name: 'длинный title', themes: [{ ...CACHE_THEME, title: 'а'.repeat(256) }] },
      { name: 'битый seed', themes: [{ ...CACHE_THEME, seeds: { ...SEEDS, primary: 'red' } }] },
      { name: 'лишний ключ', themes: [{ ...CACHE_THEME, extra: true }] },
      { name: 'дубликат ref', themes: [CACHE_THEME, CACHE_THEME] },
      { name: 'не массив', themes: {} },
    ])('неверная форма themes ($name) даёт null', ({ themes }) => {
      localStorage.setItem(GUEST_KEY, JSON.stringify({ ...ENTRY, themes }));
      expect(storage.read('guest')).toBeNull();
    });

    it('write отклоняет невалидный снимок', () => {
      storage.write('guest', { ...ENTRY, themes: [{ ...CACHE_THEME, seeds: { ...SEEDS, surface: '#fff' } }] });
      expect(storage.read('guest')).toBeNull();
    });

    it('запись без themes не ломает last-active', () => {
      storage.write('guest', ENTRY);
      storage.writeLastActiveScope('guest');
      expect(storage.readLastActiveScope()).toBe('guest');
      expect(storage.read('guest')).toEqual(ENTRY);
    });
  });

  describe('default и назначения страниц', () => {
    it('делает round-trip defaultThemeRef (строка и null) и pageThemes', () => {
      storage.write('guest', {
        ...ENTRY,
        defaultThemeRef: 'gobus',
        pageThemes: { Home: 'gobus', CardTable: 'orkhan' },
      });
      expect(storage.read('guest')).toEqual({
        ...ENTRY,
        defaultThemeRef: 'gobus',
        pageThemes: { Home: 'gobus', CardTable: 'orkhan' },
      });

      storage.write('guest', { ...ENTRY, defaultThemeRef: null, pageThemes: {} });
      expect(storage.read('guest')).toEqual({ ...ENTRY, defaultThemeRef: null, pageThemes: {} });
    });

    it('старая запись без новых полей читается с активной темой и без полей', () => {
      localStorage.setItem(GUEST_KEY, JSON.stringify(ENTRY));
      const cached = storage.read('guest');

      expect(cached).toEqual(ENTRY);
      expect(cached?.defaultThemeRef).toBeUndefined();
      expect(cached?.pageThemes).toBeUndefined();
    });

    it.each([
      { name: 'default system', entry: { ...ENTRY, defaultThemeRef: 'system' } },
      { name: 'default dark', entry: { ...ENTRY, defaultThemeRef: 'dark' } },
      { name: 'default с двоеточием', entry: { ...ENTRY, defaultThemeRef: 'user:12' } },
      { name: 'ключ страницы с дефисом', entry: { ...ENTRY, pageThemes: { 'card-table': 'gobus' } } },
      { name: 'ключ страницы с цифры', entry: { ...ENTRY, pageThemes: { '1Home': 'gobus' } } },
      { name: 'ref страницы system', entry: { ...ENTRY, pageThemes: { Home: 'system' } } },
      { name: 'ref страницы light', entry: { ...ENTRY, pageThemes: { Home: 'light' } } },
      { name: 'ref страницы битый', entry: { ...ENTRY, pageThemes: { Home: 'user:12' } } },
      { name: 'pageThemes массив', entry: { ...ENTRY, pageThemes: ['gobus'] } },
    ])('неверная форма ($name) отбрасывает всю запись', ({ entry }) => {
      localStorage.setItem(GUEST_KEY, JSON.stringify(entry));
      expect(storage.read('guest')).toBeNull();
    });

    it('write отклоняет невалидные новые поля', () => {
      storage.write('guest', { ...ENTRY, defaultThemeRef: 'system' });
      expect(storage.read('guest')).toBeNull();

      storage.write('guest', { ...ENTRY, pageThemes: { Home: 'user:12' } });
      expect(storage.read('guest')).toBeNull();
    });
  });
});
