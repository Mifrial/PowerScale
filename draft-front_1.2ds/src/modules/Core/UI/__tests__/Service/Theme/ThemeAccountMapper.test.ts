import { afterEach, describe, expect, it, vi } from 'vitest';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import { ThemeAccountMapper } from '@/modules/Core/UI/Service/Theme/ThemeAccountMapper';
import { ThemeSeedsValidator } from '@/modules/Core/UI/Service/Theme/ThemeSeedsValidator';

const mapper = new ThemeAccountMapper(new ThemeSeedsValidator());

const SEEDS: ThemeSeeds = { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' };

const USER_THEME: UserTheme = {
  id: 7,
  ref: 'user-7',
  title: 'Моя тема',
  seeds: SEEDS,
  createdAt: 100,
  updatedAt: 200,
};

function stateOf(overrides: Record<string, unknown> = {}): unknown {
  return { themes: [USER_THEME], defaultThemeRef: 'user-7', pageThemes: {}, ...overrides };
}

function expectInvalid(value: unknown): ThemeApiError {
  try {
    mapper.normalizeState(value);
  } catch (error) {
    if (error instanceof ThemeApiError) return error;
    throw error;
  }
  throw new Error('ожидалась ThemeApiError');
}

afterEach(() => {
  vi.restoreAllMocks();
});

describe('ThemeAccountMapper', () => {
  it('нормализует валидное состояние', () => {
    expect(mapper.normalizeState(stateOf({ pageThemes: { Profile: 'gobus' } }))).toEqual({
      themes: [USER_THEME],
      defaultThemeRef: 'user-7',
      pageThemes: { Profile: 'gobus' },
    });
  });

  it('отбрасывает битую тему, остальные остаются', () => {
    const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
    const broken = { ...USER_THEME, id: 8, ref: 'user-8', seeds: { ...SEEDS, primary: 'red' } };
    const state = mapper.normalizeState(stateOf({ themes: [USER_THEME, broken] }));
    expect(state.themes).toEqual([USER_THEME]);
    expect(consoleError).toHaveBeenCalled();
  });

  it('нормализует несовпадающий ref и дедуплицирует user-<id>', () => {
    const consoleWarn = vi.spyOn(console, 'warn').mockImplementation(() => {});
    const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
    const mismatched = { ...USER_THEME, ref: 'user-99' };
    const duplicate = { ...USER_THEME, title: 'Дубль' };
    const state = mapper.normalizeState(stateOf({ themes: [mismatched, duplicate] }));
    expect(state.themes).toHaveLength(1);
    expect(state.themes[0]?.ref).toBe('user-7');
    expect(state.themes[0]?.title).toBe('Моя тема');
    expect(consoleWarn).toHaveBeenCalled();
    expect(consoleError).toHaveBeenCalled();
  });

  it('оставляет default только для null, встроенной или своей темы', () => {
    const consoleWarn = vi.spyOn(console, 'warn').mockImplementation(() => {});
    expect(mapper.normalizeState(stateOf({ defaultThemeRef: 'gobus' })).defaultThemeRef).toBe('gobus');
    expect(mapper.normalizeState(stateOf({ defaultThemeRef: null })).defaultThemeRef).toBeNull();
    expect(mapper.normalizeState(stateOf({ defaultThemeRef: 'user-7' })).defaultThemeRef).toBe('user-7');
    expect(mapper.normalizeState(stateOf({ defaultThemeRef: 'light' })).defaultThemeRef).toBeNull();
    expect(mapper.normalizeState(stateOf({ defaultThemeRef: 'user-999' })).defaultThemeRef).toBeNull();
    expect(consoleWarn).toHaveBeenCalled();
  });

  it('отбрасывает невалидные записи pageThemes и не-объект', () => {
    const consoleWarn = vi.spyOn(console, 'warn').mockImplementation(() => {});
    const state = mapper.normalizeState(
      stateOf({ pageThemes: { Profile: 'gobus', 'bad key': 'fairy', UserProfile: 'user-999', Dashboard: 42 } }),
    );
    expect(state.pageThemes).toEqual({ Profile: 'gobus' });
    expect(mapper.normalizeState(stateOf({ pageThemes: 'nope' })).pageThemes).toEqual({});
    expect(consoleWarn).toHaveBeenCalled();
  });

  it('конвертирует тему в AppTheme и в снимок кэша без потери seed', () => {
    expect(mapper.toAppTheme(USER_THEME)).toEqual({
      ref: 'user-7',
      title: 'Моя тема',
      builtIn: false,
      seeds: SEEDS,
    });
    expect(mapper.toCacheTheme(USER_THEME)).toEqual({ ref: 'user-7', title: 'Моя тема', seeds: SEEDS });
  });

  it.each([
    { name: 'корень не объект', value: null },
    { name: 'корень массив', value: [] },
    { name: 'themes не массив', value: { themes: {} } },
  ])('бросает THEME_INVALID ($name)', ({ value }) => {
    expect(expectInvalid(value).code).toBe('THEME_INVALID');
  });
});
