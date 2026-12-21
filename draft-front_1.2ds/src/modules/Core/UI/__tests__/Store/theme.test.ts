import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { resetRegisteredApis } from '@/modules/Core/Engine/init';
import { COMPILER_VERSION } from '@/modules/Core/UI/Constant/Theme/Compiler/COMPILER_VERSION';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { THEME_ERROR_MESSAGES } from '@/modules/Core/UI/Constant/Theme/Error/THEME_ERROR_MESSAGES';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { IThemeApi } from '@/modules/Core/UI/Interface/Theme/IThemeApi';
import type { ThemeAccountState } from '@/modules/Core/UI/Dto/Theme/ThemeAccountState';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import { registerThemeApi } from '@/modules/Core/UI/init';
import { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
import { themeStorage } from '@/modules/Core/UI/Service/Instance/themeStorage';
import { useThemeStore } from '@/modules/Core/UI/Store/theme';

const SEEDS: ThemeSeeds = {
  schemaVersion: 1,
  mode: 'light',
  primary: '#bd1577',
  surface: '#fdf2f8',
  secondary: '#7b4bb7',
  tint: '#f9dcec',
};

function userTheme(id: number, title = `Тема ${id}`, seeds: ThemeSeeds = SEEDS): UserTheme {
  return { id, ref: `user-${id}`, title, seeds, createdAt: 100 + id, updatedAt: 100 + id };
}

function accountState(overrides: Partial<ThemeAccountState> = {}): ThemeAccountState {
  return { themes: [], defaultThemeRef: null, pageThemes: {}, ...overrides };
}

function createApi(overrides: Partial<IThemeApi> = {}): IThemeApi {
  return {
    getState: async () => accountState(),
    createTheme: async (data) => userTheme(1, data.title, data.seeds),
    updateTheme: async (themeId, patch) => ({ ...userTheme(themeId), ...patch }),
    deleteTheme: async () => undefined,
    setDefaultTheme: async () => undefined,
    setPageTheme: async () => undefined,
    clearPageTheme: async () => undefined,
    ...overrides,
  };
}

function deferred<T>() {
  let resolve: (value: T) => void = () => undefined;
  let reject: (reason?: unknown) => void = () => undefined;
  const promise = new Promise<T>((res, rej) => {
    resolve = res;
    reject = rej;
  });

  return { promise, resolve, reject };
}

beforeEach(() => {
  localStorage.clear();
  setActivePinia(createPinia());
  resetRegisteredApis();
  themeManager.replaceUserThemes([]);
  themeStorage.writeLastActiveScope('guest');
});

afterEach(() => {
  localStorage.clear();
  vi.restoreAllMocks();
});

describe('theme store', () => {
  it('loadAccount применяет состояние, регистрирует темы и пишет кэш с last-active', async () => {
    const theme = userTheme(3, 'Моя тема');
    registerThemeApi(
      createApi({
        getState: async () =>
          accountState({ themes: [theme], defaultThemeRef: theme.ref, pageThemes: { Home: theme.ref } }),
      }),
    );
    const store = useThemeStore();
    expect(store.availableThemes).toHaveLength(BUILTIN_THEMES.length);

    const loaded = await store.loadAccount(7);

    expect(loaded).toBe(true);
    expect(store.userThemes).toEqual([theme]);
    expect(store.defaultThemeRef).toBe('user-3');
    expect(store.pageThemes).toEqual({ Home: 'user-3' });
    expect(store.scope).toBe('user-7');
    expect(store.isAccountLoaded).toBe(true);
    expect(store.loading).toBe(false);
    expect(store.error).toBeNull();
    expect(store.availableThemes.map((item) => item.ref)).toEqual([
      ...BUILTIN_THEMES.map((item) => item.ref),
      'user-3',
    ]);
    expect(themeManager.listThemes().map((item) => item.ref)).toContain('user-3');

    const cached = themeStorage.read('user-7');
    expect(cached?.compilerVersion).toBe(COMPILER_VERSION);
    expect(cached?.activeRef).toBe('user-3');
    expect(cached?.themes).toEqual([{ ref: 'user-3', title: 'Моя тема', seeds: SEEDS }]);
    expect(cached?.background).toMatch(/^#[0-9a-f]{6}$/);
    expect(cached?.defaultThemeRef).toBe('user-3');
    expect(cached?.pageThemes).toEqual({ Home: 'user-3' });
    expect(themeStorage.readLastActiveScope()).toBe('user-7');
  });

  it('ошибка загрузки не перезаписывает состояние, кэш и last-active', async () => {
    const theme = userTheme(3);
    registerThemeApi(
      createApi({ getState: async () => accountState({ themes: [theme], defaultThemeRef: theme.ref }) }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);
    const cachedBefore = themeStorage.read('user-7');

    registerThemeApi(
      createApi({
        getState: async () => {
          throw new ThemeApiError('INTERNAL', 'boom');
        },
      }),
    );
    const loaded = await store.loadAccount(7);

    expect(loaded).toBe(false);
    expect(store.error).toBe(THEME_ERROR_MESSAGES.INTERNAL);
    expect(store.isAccountLoaded).toBe(false);
    expect(store.loading).toBe(false);
    expect(store.userThemes).toEqual([theme]);
    expect(themeStorage.read('user-7')).toEqual(cachedBefore);
    expect(themeStorage.readLastActiveScope()).toBe('user-7');
  });

  it('clearAccount во время getState отменяет загрузку и не применяет результат', async () => {
    const gate = deferred<ThemeAccountState>();
    let signal: AbortSignal | undefined;
    registerThemeApi(
      createApi({
        getState: (requestSignal) => {
          signal = requestSignal;

          return gate.promise;
        },
      }),
    );
    const store = useThemeStore();
    const pending = store.loadAccount(7);
    expect(store.loading).toBe(true);

    store.clearAccount();
    expect(signal?.aborted).toBe(true);

    gate.resolve(accountState({ themes: [userTheme(3)] }));
    await expect(pending).resolves.toBe(false);
    expect(store.userThemes).toEqual([]);
    expect(store.isAccountLoaded).toBe(false);
    expect(store.loading).toBe(false);
    expect(store.scope).toBe('guest');
    expect(themeStorage.readLastActiveScope()).toBe('guest');
    expect(themeManager.listThemes().some((item) => item.ref === 'user-3')).toBe(false);
  });

  it('reject старой загрузки не перетирает error и loading новой', async () => {
    const firstGate = deferred<ThemeAccountState>();
    const secondGate = deferred<ThemeAccountState>();
    let call = 0;
    registerThemeApi(
      createApi({
        getState: () => {
          call += 1;

          return call === 1 ? firstGate.promise : secondGate.promise;
        },
      }),
    );
    const store = useThemeStore();
    const firstLoad = store.loadAccount(7);
    const secondLoad = store.loadAccount(8);

    firstGate.reject(new ThemeApiError('INTERNAL', 'old'));
    await expect(firstLoad).resolves.toBe(false);
    expect(store.error).toBeNull();
    expect(store.loading).toBe(true);

    secondGate.resolve(accountState({ themes: [userTheme(4)] }));
    await expect(secondLoad).resolves.toBe(true);
    expect(store.scope).toBe('user-8');
    expect(store.error).toBeNull();
    expect(store.loading).toBe(false);
  });

  it('setDefaultTheme оптимистичен и откатывается при ошибке', async () => {
    const gate = deferred<void>();
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [userTheme(3)] }),
        setDefaultTheme: () => gate.promise,
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);
    const cacheBefore = themeStorage.read('user-7');

    const request = store.setDefaultTheme('user-3');
    expect(store.defaultThemeRef).toBe('user-3');
    expect(store.saving).toBe(true);
    expect(themeStorage.read('user-7')?.activeRef).toBe('user-3');

    gate.reject(new ThemeApiError('THEME_CONFLICT', 'conflict'));
    await expect(request).rejects.toMatchObject({ code: 'THEME_CONFLICT' });

    expect(store.defaultThemeRef).toBeNull();
    expect(themeStorage.read('user-7')).toEqual(cacheBefore);
    expect(store.error).toBe(THEME_ERROR_MESSAGES.THEME_CONFLICT);
    expect(store.saving).toBe(false);
  });

  it('откат default без прежнего кэша возвращает активную тему к resolved default', async () => {
    registerThemeApi(
      createApi({
        setDefaultTheme: async () => {
          throw new ThemeApiError('INTERNAL', 'boom');
        },
      }),
    );
    const store = useThemeStore();

    await expect(store.setDefaultTheme('gobus')).rejects.toMatchObject({ code: 'INTERNAL' });

    expect(store.defaultThemeRef).toBeNull();
    expect(themeStorage.read('guest')?.activeRef).toBe('fairy');
  });

  it('ответ старого запроса default не откатывает более новый выбор', async () => {
    const firstGate = deferred<void>();
    const secondGate = deferred<void>();
    let call = 0;
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [userTheme(3), userTheme(4)] }),
        setDefaultTheme: () => {
          call += 1;

          return call === 1 ? firstGate.promise : secondGate.promise;
        },
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);

    const first = store.setDefaultTheme('user-3');
    const second = store.setDefaultTheme('user-4');
    firstGate.reject(new ThemeApiError('INTERNAL', 'old'));
    await expect(first).rejects.toMatchObject({ code: 'INTERNAL' });

    expect(store.defaultThemeRef).toBe('user-4');
    expect(store.error).toBeNull();
    expect(store.saving).toBe(true);

    secondGate.resolve();
    await expect(second).resolves.toBeUndefined();
    expect(store.saving).toBe(false);
  });

  it('createTheme и updateTheme пессимистичны: состояние меняется после ответа сервера', async () => {
    const created = userTheme(3, 'Новая');
    const updated = { ...created, title: 'Обновлённая', seeds: { ...SEEDS, primary: '#1565a8' } };
    const createGate = deferred<UserTheme>();
    const updateGate = deferred<UserTheme>();
    registerThemeApi(
      createApi({
        createTheme: () => createGate.promise,
        updateTheme: () => updateGate.promise,
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);

    const createRequest = store.createTheme('Новая', SEEDS);
    expect(store.userThemes).toEqual([]);
    expect(store.saving).toBe(true);
    createGate.resolve(created);
    await expect(createRequest).resolves.toEqual(created);
    expect(store.userThemes).toEqual([created]);
    expect(themeManager.listThemes().map((item) => item.ref)).toContain('user-3');
    expect(themeStorage.read('user-7')?.themes).toEqual([{ ref: 'user-3', title: 'Новая', seeds: SEEDS }]);

    const updateRequest = store.updateTheme(3, { title: 'Обновлённая', seeds: updated.seeds });
    expect(store.userThemes[0]?.title).toBe('Новая');
    updateGate.resolve(updated);
    await expect(updateRequest).resolves.toEqual(updated);
    expect(store.userThemes).toEqual([updated]);
    expect(themeManager.listThemes().find((item) => item.ref === 'user-3')?.title).toBe('Обновлённая');
    expect(themeStorage.read('user-7')?.themes?.[0]?.seeds).toEqual(updated.seeds);
    expect(store.saving).toBe(false);
  });

  it('ошибки create/update/delete пишут error и пробрасываются', async () => {
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [userTheme(3)] }),
        createTheme: async () => {
          throw new ThemeApiError('THEME_LIMIT', 'limit');
        },
        updateTheme: async () => {
          throw new ThemeApiError('THEME_DUPLICATE', 'dup');
        },
        deleteTheme: async () => {
          throw new ThemeApiError('THEME_NOT_FOUND', 'gone');
        },
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);

    await expect(store.createTheme('Лишняя', SEEDS)).rejects.toMatchObject({ code: 'THEME_LIMIT' });
    expect(store.error).toBe(THEME_ERROR_MESSAGES.THEME_LIMIT);

    await expect(store.updateTheme(3, { title: 'Дубль' })).rejects.toMatchObject({ code: 'THEME_DUPLICATE' });
    expect(store.error).toBe(THEME_ERROR_MESSAGES.THEME_DUPLICATE);

    await expect(store.deleteTheme(3)).rejects.toMatchObject({ code: 'THEME_NOT_FOUND' });
    expect(store.error).toBe(THEME_ERROR_MESSAGES.THEME_NOT_FOUND);
    expect(store.saving).toBe(false);
  });

  it('deleteTheme чистит default, pageThemes и кэш, пересчитывая активную тему', async () => {
    const first = userTheme(3);
    const second = userTheme(4);
    registerThemeApi(
      createApi({
        getState: async () =>
          accountState({
            themes: [first, second],
            defaultThemeRef: first.ref,
            pageThemes: { Home: first.ref, Other: second.ref },
          }),
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);
    expect(themeStorage.read('user-7')?.activeRef).toBe('user-3');

    await store.deleteTheme(3);

    expect(store.userThemes).toEqual([second]);
    expect(store.defaultThemeRef).toBeNull();
    expect(store.pageThemes).toEqual({ Other: 'user-4' });
    expect(themeManager.listThemes().map((item) => item.ref)).not.toContain('user-3');
    const cached = themeStorage.read('user-7');
    expect(cached?.activeRef).toBe('fairy');
    expect(cached?.themes).toEqual([{ ref: 'user-4', title: second.title, seeds: second.seeds }]);
    expect(cached?.defaultThemeRef).toBeNull();
    expect(cached?.pageThemes).toEqual({ Other: 'user-4' });
  });

  it.each(['THEME_LIMIT', 'THEME_DUPLICATE'])(
    'ошибка %s пробрасывается с кодом и не меняет список',
    async (errorCode) => {
      registerThemeApi(
        createApi({
          createTheme: async () => {
            throw new ThemeApiError(errorCode, errorCode);
          },
        }),
      );
      const store = useThemeStore();
      await store.loadAccount(7);

      await expect(store.createTheme('Лишняя', SEEDS)).rejects.toMatchObject({ code: errorCode });
      expect(store.userThemes).toEqual([]);
      expect(store.error).toBe(THEME_ERROR_MESSAGES[errorCode]);
      expect(store.saving).toBe(false);
    },
  );

  it('ответ create после clearAccount не пишется в гостевые store, кэш и реестр', async () => {
    const gate = deferred<UserTheme>();
    registerThemeApi(createApi({ createTheme: () => gate.promise }));
    const store = useThemeStore();
    await store.loadAccount(7);
    const userCacheBefore = themeStorage.read('user-7');

    const pending = store.createTheme('Поздняя', SEEDS);
    store.clearAccount();
    gate.resolve(userTheme(9, 'Поздняя'));

    await expect(pending).resolves.toMatchObject({ id: 9 });
    expect(store.userThemes).toEqual([]);
    expect(store.scope).toBe('guest');
    expect(store.saving).toBe(false);
    expect(themeStorage.read('guest')).toBeNull();
    expect(themeStorage.read('user-7')).toEqual(userCacheBefore);
    expect(themeManager.listThemes().some((item) => item.ref === 'user-9')).toBe(false);
  });

  it('ответ update после clearAccount не пишется в гостевые store, кэш и реестр', async () => {
    const gate = deferred<UserTheme>();
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [userTheme(3)] }),
        updateTheme: () => gate.promise,
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);
    const userCacheBefore = themeStorage.read('user-7');

    const pending = store.updateTheme(3, { title: 'Поздняя' });
    store.clearAccount();
    gate.resolve(userTheme(3, 'Поздняя'));

    await expect(pending).resolves.toMatchObject({ title: 'Поздняя' });
    expect(store.userThemes).toEqual([]);
    expect(store.scope).toBe('guest');
    expect(store.saving).toBe(false);
    expect(themeStorage.read('guest')).toBeNull();
    expect(themeStorage.read('user-7')).toEqual(userCacheBefore);
    expect(themeManager.listThemes().some((item) => item.ref === 'user-3')).toBe(false);
  });

  it('ответ delete после clearAccount не создаёт гостевой кэш', async () => {
    const gate = deferred<void>();
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [userTheme(3)], defaultThemeRef: 'user-3' }),
        deleteTheme: () => gate.promise,
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);

    const pending = store.deleteTheme(3);
    store.clearAccount();
    gate.resolve();
    await pending;

    expect(store.scope).toBe('guest');
    expect(store.defaultThemeRef).toBeNull();
    expect(themeStorage.read('guest')).toBeNull();
    expect(themeStorage.readLastActiveScope()).toBe('guest');
  });

  it('canCreateTheme становится false при 20 темах', async () => {
    const themes = Array.from({ length: 20 }, (_, index) => userTheme(index + 1));
    registerThemeApi(createApi({ getState: async () => accountState({ themes }) }));
    const store = useThemeStore();
    await store.loadAccount(7);

    expect(store.canCreateTheme).toBe(false);
  });

  it('clearAccount не удаляет кэш пользователя и переводит last-active на guest', async () => {
    registerThemeApi(createApi({ getState: async () => accountState({ themes: [userTheme(3)] }) }));
    const store = useThemeStore();
    await store.loadAccount(7);
    const cached = themeStorage.read('user-7');

    store.clearAccount();

    expect(themeStorage.read('user-7')).toEqual(cached);
    expect(themeStorage.readLastActiveScope()).toBe('guest');
    expect(store.scope).toBe('guest');
    expect(store.userThemes).toEqual([]);
    expect(store.isAccountLoaded).toBe(false);
    expect(store.accountUserId).toBeNull();
  });

  it('retry повторяет загрузку и возвращает true после успеха', async () => {
    registerThemeApi(
      createApi({
        getState: async () => {
          throw new ThemeApiError('INTERNAL', 'boom');
        },
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);
    expect(store.error).not.toBeNull();

    registerThemeApi(createApi({ getState: async () => accountState({ themes: [userTheme(3)] }) }));

    await expect(store.retry()).resolves.toBe(true);
    expect(store.error).toBeNull();
    expect(store.isAccountLoaded).toBe(true);
    expect(store.userThemes).toHaveLength(1);
  });

  it('retry без accountUserId не ходит в API', async () => {
    const getState = vi.fn(async () => accountState());
    registerThemeApi(createApi({ getState }));
    const store = useThemeStore();

    await expect(store.retry()).resolves.toBe(false);
    expect(getState).not.toHaveBeenCalled();
  });

  it('pageThemes сохраняется, но резолвер не вызывается', async () => {
    const applyForRoute = vi.spyOn(themeManager, 'applyForRoute');
    registerThemeApi(createApi({ getState: async () => accountState({ pageThemes: { Home: 'fairy' } }) }));
    const store = useThemeStore();

    await store.loadAccount(7);

    expect(store.pageThemes).toEqual({ Home: 'fairy' });
    expect(applyForRoute).not.toHaveBeenCalled();
  });

  it('setPageTheme оптимистичен: карта, API и кэш; откат и error при reject', async () => {
    const gate = deferred<void>();
    const setPageTheme = vi.fn(() => gate.promise);
    registerThemeApi(createApi({ getState: async () => accountState({ themes: [userTheme(3)] }), setPageTheme }));
    const store = useThemeStore();
    await store.loadAccount(7);
    const cacheBefore = themeStorage.read('user-7');

    const request = store.setPageTheme('Home', 'user-3');
    expect(store.pageThemes).toEqual({ Home: 'user-3' });
    expect(setPageTheme).toHaveBeenCalledWith('Home', 'user-3');
    expect(themeStorage.read('user-7')?.pageThemes).toEqual({ Home: 'user-3' });
    expect(store.saving).toBe(true);

    gate.reject(new ThemeApiError('THEME_NOT_FOUND', 'gone'));
    await expect(request).rejects.toMatchObject({ code: 'THEME_NOT_FOUND' });

    expect(store.pageThemes).toEqual({});
    expect(themeStorage.read('user-7')).toEqual(cacheBefore);
    expect(store.error).toBe(THEME_ERROR_MESSAGES.THEME_NOT_FOUND);
    expect(store.saving).toBe(false);
  });

  it('clearPageTheme оптимистично снимает ключ, зовёт API и откатывает при ошибке', async () => {
    const gate = deferred<void>();
    const clearPageTheme = vi.fn(() => gate.promise);
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [userTheme(3)], pageThemes: { Home: 'user-3' } }),
        clearPageTheme,
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);

    const request = store.clearPageTheme('Home');
    expect(store.pageThemes).toEqual({});
    expect(clearPageTheme).toHaveBeenCalledWith('Home');
    expect(themeStorage.read('user-7')?.pageThemes).toEqual({});

    gate.reject(new ThemeApiError('INTERNAL', 'boom'));
    await expect(request).rejects.toMatchObject({ code: 'INTERNAL' });

    expect(store.pageThemes).toEqual({ Home: 'user-3' });
    expect(themeStorage.read('user-7')?.pageThemes).toEqual({ Home: 'user-3' });
    expect(store.error).toBe(THEME_ERROR_MESSAGES.INTERNAL);
    expect(store.saving).toBe(false);
  });

  it('ответ старого запроса страницы не откатывает новый выбор того же ключа', async () => {
    const firstGate = deferred<void>();
    const secondGate = deferred<void>();
    let call = 0;
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [userTheme(3), userTheme(4)] }),
        setPageTheme: () => {
          call += 1;

          return call === 1 ? firstGate.promise : secondGate.promise;
        },
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);

    const first = store.setPageTheme('Home', 'user-3');
    const second = store.setPageTheme('Home', 'user-4');
    firstGate.reject(new ThemeApiError('INTERNAL', 'old'));
    await expect(first).rejects.toMatchObject({ code: 'INTERNAL' });

    expect(store.pageThemes).toEqual({ Home: 'user-4' });
    expect(store.error).toBeNull();
    expect(store.saving).toBe(true);

    secondGate.resolve();
    await expect(second).resolves.toBeUndefined();
    expect(store.saving).toBe(false);
    expect(store.pageThemes).toEqual({ Home: 'user-4' });
  });

  it('persistCache не кладёт default и страницы в гостевую запись', async () => {
    registerThemeApi(createApi());
    const store = useThemeStore();

    await store.setDefaultTheme('gobus');

    const cached = themeStorage.read('guest');
    expect(cached?.activeRef).toBe('gobus');
    expect(cached?.defaultThemeRef).toBeUndefined();
    expect(cached?.pageThemes).toBeUndefined();
  });

  it('store не применяет тему сам: applyForRoute и applyTheme не вызываются', async () => {
    const applyForRoute = vi.spyOn(themeManager, 'applyForRoute');
    const applyTheme = vi.spyOn(themeManager, 'applyTheme');
    registerThemeApi(
      createApi({
        getState: async () => accountState({ themes: [userTheme(3)], pageThemes: { Home: 'user-3' } }),
      }),
    );
    const store = useThemeStore();
    await store.loadAccount(7);
    await store.setPageTheme('Home', 'fairy');
    await store.clearPageTheme('Home');
    await store.deleteTheme(3);

    expect(applyForRoute).not.toHaveBeenCalled();
    expect(applyTheme).not.toHaveBeenCalled();
  });
});
