import { describe, expect, it, vi } from 'vitest';
import type { ActionResponse } from '@/modules/Core/Engine/Dto/ActionResponse';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import { ThemeApi } from '@/modules/Core/UI/Service/Theme/ThemeApi';

const SEEDS: ThemeSeeds = { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' };
const THEME: UserTheme = { id: 7, ref: 'user-7', title: 'Моя тема', seeds: SEEDS, createdAt: 100, updatedAt: 200 };

function createApi(response: ActionResponse<unknown>) {
  const runAction = vi.fn().mockResolvedValue(response);

  return { api: new ThemeApi({ runAction } as unknown as Engine), runAction };
}

async function errorOf(promise: Promise<unknown>): Promise<ThemeApiError> {
  try {
    await promise;
  } catch (error) {
    if (error instanceof ThemeApiError) return error;
    throw error;
  }
  throw new Error('ожидалась ThemeApiError');
}

describe('ThemeApi', () => {
  it('getState шлёт theme.getState с signal и нормализует состояние', async () => {
    const { api, runAction } = createApi({
      success: true,
      data: { themes: [THEME], defaultThemeRef: 'user-7', pageThemes: { Profile: 'gobus' } },
    });
    const signal = new AbortController().signal;
    const state = await api.getState(signal);
    expect(runAction).toHaveBeenCalledWith('theme.getState', undefined, signal);
    expect(state.themes).toEqual([THEME]);
    expect(state.defaultThemeRef).toBe('user-7');
    expect(state.pageThemes).toEqual({ Profile: 'gobus' });
  });

  it('createTheme шлёт title и seeds одним payload', async () => {
    const { api, runAction } = createApi({ success: true, data: THEME });
    const signal = new AbortController().signal;
    const created = await api.createTheme({ title: 'Новая', seeds: SEEDS }, signal);
    expect(runAction).toHaveBeenCalledWith('theme.create', { title: 'Новая', seeds: SEEDS }, signal);
    expect(created).toEqual(THEME);
  });

  it('updateTheme не шлёт undefined-ключи', async () => {
    const { api, runAction } = createApi({ success: true, data: THEME });
    await api.updateTheme(7, { title: 'Новое' });
    expect(runAction.mock.calls[0]?.[1]).toEqual({ themeId: 7, title: 'Новое' });
    expect(runAction.mock.calls[0]?.[1]).not.toHaveProperty('seeds');
  });

  it('updateTheme шлёт seeds, если они переданы', async () => {
    const { api, runAction } = createApi({ success: true, data: THEME });
    await api.updateTheme(7, { seeds: SEEDS });
    expect(runAction.mock.calls[0]?.[1]).toEqual({ themeId: 7, seeds: SEEDS });
  });

  it('setDefaultTheme(null) шлёт ключ themeRef со значением null', async () => {
    const { api, runAction } = createApi({ success: true, data: { defaultThemeRef: null } });
    await api.setDefaultTheme(null);
    expect(runAction.mock.calls[0]?.[1]).toEqual({ themeRef: null });
  });

  it('deleteTheme, setPageTheme и clearPageTheme не требуют данных', async () => {
    const { api, runAction } = createApi({ success: true, data: null });
    await expect(api.deleteTheme(7)).resolves.toBeUndefined();
    await expect(api.setPageTheme('Profile', 'fairy')).resolves.toBeUndefined();
    await expect(api.clearPageTheme('Profile')).resolves.toBeUndefined();
    expect(runAction.mock.calls.map((call) => [call[0], call[1]])).toEqual([
      ['theme.delete', { themeId: 7 }],
      ['theme.setPageTheme', { pageKey: 'Profile', themeRef: 'fairy' }],
      ['theme.clearPageTheme', { pageKey: 'Profile' }],
    ]);
  });

  it('конверт с ошибкой превращается в ThemeApiError с code, message и details', async () => {
    const { api } = createApi({
      success: false,
      data: null,
      error: { code: 'THEME_DUPLICATE', message: 'Theme is duplicate', details: { title: 'Моя тема' } },
    });
    const error = await errorOf(api.createTheme({ title: 'Моя тема', seeds: SEEDS }));
    expect(error.code).toBe('THEME_DUPLICATE');
    expect(error.message).toBe('Theme is duplicate');
    expect(error.details).toEqual({ title: 'Моя тема' });
  });

  it('успех без нужных данных — ошибка INTERNAL', async () => {
    const { api } = createApi({ success: true, data: null });
    expect((await errorOf(api.getState())).code).toBe('INTERNAL');
    expect((await errorOf(api.createTheme({ title: 'Новая', seeds: SEEDS }))).code).toBe('INTERNAL');
  });

  it('ошибка без кода получает INTERNAL', async () => {
    const { api } = createApi({ success: false, data: null });
    expect((await errorOf(api.deleteTheme(7))).code).toBe('INTERNAL');
  });
});
