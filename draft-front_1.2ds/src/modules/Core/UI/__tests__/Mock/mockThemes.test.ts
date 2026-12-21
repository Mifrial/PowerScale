import { beforeEach, describe, expect, it } from 'vitest';
import { getCurrentUserId, mockLogin, mockLogout } from '@/modules/Core/Auth/Mock/mockAuth';
import { CONTRAST_THRESHOLDS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_THRESHOLDS';
import { THEME_COMPILER_CONFIG } from '@/modules/Core/UI/Constant/Theme/Compiler/THEME_COMPILER_CONFIG';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import {
  MOCK_DARK_THEME_REF,
  mockClearPageTheme,
  mockCreateTheme,
  mockDeleteTheme,
  mockGetThemeState,
  mockSetDefaultTheme,
  mockSetPageTheme,
  mockUpdateTheme,
  resetMockThemes,
} from '@/modules/Core/UI/Mock/mockThemes';
import { ColorMathService } from '@/modules/Core/UI/Service/Theme/ColorMathService';
import { ThemeCompiler } from '@/modules/Core/UI/Service/Theme/ThemeCompiler';

const SEEDS: ThemeSeeds = { schemaVersion: 1, mode: 'light', primary: '#1565a8', surface: '#f2f8fd' };

async function errorOf(promise: Promise<unknown>): Promise<ThemeApiError> {
  try {
    await promise;
  } catch (error) {
    if (error instanceof ThemeApiError) return error;
    throw error;
  }
  throw new Error('ожидалась ThemeApiError');
}

beforeEach(async () => {
  if (getCurrentUserId() !== 1) {
    await mockLogout();
  }
  sessionStorage.clear();
  resetMockThemes();
});

describe('mockThemes', () => {
  it('отдаёт фикстуру пользователя 1 и копии состояния', async () => {
    const state = await mockGetThemeState();
    expect(state.themes).toHaveLength(2);
    expect(state.themes[0]?.title).toBe('Моя тема');
    expect(state.defaultThemeRef).toBeNull();
    expect(state.pageThemes).toEqual({});

    state.themes[0]!.title = 'Мутация снаружи';
    expect((await mockGetThemeState()).themes[0]?.title).toBe('Моя тема');
  });

  it('изолирует аккаунты по пользователю', async () => {
    await mockCreateTheme({ title: 'Вторая', seeds: SEEDS });
    await mockLogin('admin', 'test');
    expect((await mockGetThemeState()).themes).toEqual([]);
    await mockLogout();
    expect((await mockGetThemeState()).themes.map((theme) => theme.title)).toEqual([
      'Моя тема',
      'Тёмная тема',
      'Вторая',
    ]);
  });

  it('тёмная фикстура user-2 доступна пользователю 1', async () => {
    const state = await mockGetThemeState();
    expect(state.themes[1]?.ref).toBe(MOCK_DARK_THEME_REF);
    expect(state.themes[1]?.title).toBe('Тёмная тема');
    expect(state.themes[1]?.seeds.mode).toBe('dark');
  });

  it('seed-ы фикстур компилируются: контраст проверяет сам компилятор', async () => {
    const compiler = new ThemeCompiler(new ColorMathService(), THEME_COMPILER_CONFIG, CONTRAST_THRESHOLDS);
    const state = await mockGetThemeState();
    expect(state.themes).toHaveLength(2);
    for (const theme of state.themes) {
      const compiled = compiler.compile(theme.seeds);
      expect(compiled.dark, theme.ref).toBe(theme.seeds.mode === 'dark');
    }
  });

  it('создаёт, переименовывает и удаляет тему', async () => {
    const created = await mockCreateTheme({ title: '  Вторая  ', seeds: SEEDS });
    expect(created.title).toBe('Вторая');
    expect(created.ref).toBe(`user-${created.id}`);

    const renamed = await mockUpdateTheme(created.id, { title: 'Переименованная' });
    expect(renamed.title).toBe('Переименованная');

    await mockDeleteTheme(created.id);
    expect((await mockGetThemeState()).themes).toHaveLength(2);
  });

  it('обновляет seed и название одновременно и сохраняет их в состоянии', async () => {
    const created = await mockCreateTheme({ title: 'Вторая', seeds: SEEDS });
    const nextSeeds: ThemeSeeds = { ...SEEDS, mode: 'dark', primary: '#ff7ac8', surface: '#201320' };

    const updated = await mockUpdateTheme(created.id, { title: 'Тёмная', seeds: nextSeeds });

    expect(updated.title).toBe('Тёмная');
    expect(updated.seeds).toEqual(nextSeeds);
    const stored = (await mockGetThemeState()).themes.find((theme) => theme.id === created.id);
    expect(stored?.title).toBe('Тёмная');
    expect(stored?.seeds).toEqual(nextSeeds);
  });

  it('назначает default и страницы, upsert и идемпотентный clear', async () => {
    await mockSetDefaultTheme('gobus');
    expect((await mockGetThemeState()).defaultThemeRef).toBe('gobus');

    await mockSetPageTheme('Profile', 'gobus');
    await mockSetPageTheme('Profile', 'user-1');
    expect((await mockGetThemeState()).pageThemes).toEqual({ Profile: 'user-1' });

    await mockClearPageTheme('Profile');
    await mockClearPageTheme('Profile');
    expect((await mockGetThemeState()).pageThemes).toEqual({});
  });

  it('удаление темы чистит default и строки pageThemes', async () => {
    await mockSetDefaultTheme('user-1');
    await mockSetPageTheme('Profile', 'user-1');
    await mockSetPageTheme('Dashboard', 'fairy');

    await mockDeleteTheme(1);

    const state = await mockGetThemeState();
    expect(state.defaultThemeRef).toBeNull();
    expect(state.pageThemes).toEqual({ Dashboard: 'fairy' });
  });

  it('отклоняет дубль названия', async () => {
    expect((await errorOf(mockCreateTheme({ title: 'Моя тема', seeds: SEEDS }))).code).toBe('THEME_DUPLICATE');
    const second = await mockCreateTheme({ title: 'Вторая', seeds: SEEDS });
    expect((await errorOf(mockUpdateTheme(second.id, { title: 'Моя тема' }))).code).toBe('THEME_DUPLICATE');
    expect((await errorOf(mockUpdateTheme(1, { title: 'Вторая' }))).code).toBe('THEME_DUPLICATE');
  });

  it('держит лимит 20 тем', async () => {
    for (let i = 3; i <= 20; i += 1) {
      await mockCreateTheme({ title: `Тема ${i}`, seeds: SEEDS });
    }
    expect((await errorOf(mockCreateTheme({ title: 'Двадцать первая', seeds: SEEDS }))).code).toBe('THEME_LIMIT');
  });

  it('чужой id неотличим от несуществующего', async () => {
    const created = await mockCreateTheme({ title: 'Вторая', seeds: SEEDS });
    await mockLogin('admin', 'test');
    expect((await errorOf(mockUpdateTheme(created.id, { title: 'Чужая' }))).code).toBe('THEME_NOT_FOUND');
    expect((await errorOf(mockDeleteTheme(created.id))).code).toBe('THEME_NOT_FOUND');
  });

  it('отклоняет невалидный seed, pageKey и themeRef', async () => {
    expect((await errorOf(mockCreateTheme({ title: 'Битая', seeds: { ...SEEDS, primary: 'red' } }))).code).toBe(
      'THEME_INVALID',
    );
    expect((await errorOf(mockUpdateTheme(1, {}))).code).toBe('THEME_INVALID');
    expect((await errorOf(mockSetPageTheme('bad key', 'fairy'))).code).toBe('THEME_INVALID');
    expect((await errorOf(mockClearPageTheme('bad key'))).code).toBe('THEME_INVALID');
    expect((await errorOf(mockSetDefaultTheme('light'))).code).toBe('THEME_INVALID');
    expect((await errorOf(mockSetDefaultTheme('user-999'))).code).toBe('THEME_NOT_FOUND');
    expect((await errorOf(mockSetPageTheme('Profile', 'user-999'))).code).toBe('THEME_NOT_FOUND');
  });

  it('resetMockThemes возвращает фикстуру', async () => {
    await mockCreateTheme({ title: 'Вторая', seeds: SEEDS });
    resetMockThemes();
    const state = await mockGetThemeState();
    expect(state.themes).toHaveLength(2);
    expect(state.themes[0]?.ref).toBe('user-1');
    expect(state.defaultThemeRef).toBeNull();
  });
});
