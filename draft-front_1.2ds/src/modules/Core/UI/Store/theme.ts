import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { THEME_ACCOUNT_LIMITS } from '@/modules/Core/UI/Constant/Theme/Account/THEME_ACCOUNT_LIMITS';
import { COMPILER_VERSION } from '@/modules/Core/UI/Constant/Theme/Compiler/COMPILER_VERSION';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { GLOBAL_DEFAULT_THEME_REF } from '@/modules/Core/UI/Constant/Theme/Registry/GLOBAL_DEFAULT_THEME_REF';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import type { UserThemePatch } from '@/modules/Core/UI/Dto/Theme/UserThemePatch';
import type { ThemeStorageScope } from '@/modules/Core/UI/Enum/Theme/ThemeStorageScope';
import { getThemeApi } from '@/modules/Core/UI/init';
import { themeAccountMapper } from '@/modules/Core/UI/Service/Instance/themeAccountMapper';
import { themeErrorPresenter } from '@/modules/Core/UI/Service/Instance/themeErrorPresenter';
import { themeManager } from '@/modules/Core/UI/Service/Instance/themeManager';
import { themeRegistry } from '@/modules/Core/UI/Service/Instance/themeRegistry';
import { themeStorage } from '@/modules/Core/UI/Service/Instance/themeStorage';

function isAbortError(value: unknown): boolean {
  return typeof value === 'object' && value !== null && 'name' in value && value.name === 'AbortError';
}

/**
 * Состояние тем аккаунта: загрузка после checkAuth, выбор по умолчанию и CRUD
 * пользовательских тем. Vuetify не трогает: применение темы остаётся на краях.
 */
export const useThemeStore = defineStore('theme', () => {
  const userThemes = ref<UserTheme[]>([]);
  const defaultThemeRef = ref<string | null>(null);
  const pageThemes = ref<Record<string, string>>({});
  const scope = ref<ThemeStorageScope>('guest');
  const accountUserId = ref<number | null>(null);
  const isAccountLoaded = ref(false);
  const loading = ref(false);
  const saving = ref(false);
  const error = ref<string | null>(null);

  // Поколение загрузки, контроллер отмены и номера запросов не реактивны:
  // это управление гонками, а не состояние UI.
  let generation = 0;
  let loadAbort: AbortController | null = null;
  let defaultRequest = 0;
  const pageRequests = new Map<string, number>();

  const userAppThemes = computed(() => userThemes.value.map((theme) => themeAccountMapper.toAppTheme(theme)));
  const availableThemes = computed(() => [...BUILTIN_THEMES, ...userAppThemes.value]);
  const resolvedDefaultRef = computed(() => defaultThemeRef.value ?? GLOBAL_DEFAULT_THEME_REF);
  const canCreateTheme = computed(() => userThemes.value.length < THEME_ACCOUNT_LIMITS.maxThemesPerUser);

  /**
   * Пишет снимок кэша в текущий scope: активный ref, фон, пользовательские темы
   * и состояние страниц. Без activeRef сохраняется текущий выбор
   * (предпросмотр галереи не затирается). Гостю default и назначения страниц
   * не пишутся: его activeRef остаётся выбором темы, а не default-ом.
   */
  function persistCache(activeRef?: string, markLastActive = false): void {
    const targetScope = scope.value;
    const cached = themeStorage.read(targetScope);
    const refToPersist = activeRef ?? cached?.activeRef ?? resolvedDefaultRef.value;
    const accountFields =
      targetScope === 'guest'
        ? {}
        : {
            defaultThemeRef: defaultThemeRef.value,
            pageThemes: { ...pageThemes.value },
          };
    themeStorage.write(targetScope, {
      compilerVersion: COMPILER_VERSION,
      activeRef: refToPersist,
      background: resolveBackground(refToPersist),
      themes: userThemes.value.map((theme) => themeAccountMapper.toCacheTheme(theme)),
      ...accountFields,
    });
    if (markLastActive) {
      themeStorage.writeLastActiveScope(targetScope);
    }
  }

  function resolveBackground(themeRef: string): string {
    try {
      return themeManager.getDefinition(themeRef).colors?.background ?? '';
    } catch {
      try {
        return themeManager.getDefinition(GLOBAL_DEFAULT_THEME_REF).colors?.background ?? '';
      } catch {
        return '';
      }
    }
  }

  /**
   * Загружает темы аккаунта после checkAuth. Поколение и abort защищают от гонки
   * «быстрый logout/login»: устаревшая загрузка не применяет результат и не трогает error/loading.
   */
  async function loadAccount(userId: number): Promise<boolean> {
    generation += 1;
    const requestGeneration = generation;
    const controller = new AbortController();
    loadAbort?.abort();
    loadAbort = controller;
    defaultRequest += 1;
    saving.value = false;
    accountUserId.value = userId;
    isAccountLoaded.value = false;
    loading.value = true;
    error.value = null;
    try {
      const state = await getThemeApi().getState(controller.signal);
      if (requestGeneration !== generation) {
        return false;
      }
      userThemes.value = state.themes;
      defaultThemeRef.value = state.defaultThemeRef;
      pageThemes.value = state.pageThemes;
      themeManager.replaceUserThemes(userAppThemes.value);
      scope.value = `user-${userId}`;
      isAccountLoaded.value = true;
      persistCache(resolvedDefaultRef.value, true);

      return true;
    } catch (caught) {
      if (requestGeneration !== generation || isAbortError(caught)) {
        return false;
      }
      error.value = themeErrorPresenter.present(caught);

      return false;
    } finally {
      if (requestGeneration === generation) {
        loading.value = false;
        loadAbort = null;
      }
    }
  }

  /**
   * Сбрасывает состояние аккаунта и переводит last-active на guest.
   * Кэш user-<id> не удаляется: при следующем входе он останется снимком для раннего старта.
   */
  function clearAccount(): void {
    generation += 1;
    loadAbort?.abort();
    loadAbort = null;
    defaultRequest += 1;
    userThemes.value = [];
    defaultThemeRef.value = null;
    pageThemes.value = {};
    accountUserId.value = null;
    isAccountLoaded.value = false;
    loading.value = false;
    saving.value = false;
    error.value = null;
    scope.value = 'guest';
    themeManager.replaceUserThemes([]);
    themeStorage.writeLastActiveScope('guest');
  }

  /**
   * Оптимистично меняет тему по умолчанию и откатывает при ошибке.
   * Сериализация по последнему запросу: ответ старого клика не отменяет более новый выбор.
   */
  async function setDefaultTheme(themeRef: string | null): Promise<void> {
    const request = ++defaultRequest;
    const previousDefault = defaultThemeRef.value;
    const previousCache = themeStorage.read(scope.value);
    defaultThemeRef.value = themeRef;
    saving.value = true;
    error.value = null;
    persistCache(resolvedDefaultRef.value);
    try {
      await getThemeApi().setDefaultTheme(themeRef);
    } catch (caught) {
      if (request === defaultRequest) {
        defaultThemeRef.value = previousDefault;
        if (previousCache) {
          themeStorage.write(scope.value, previousCache);
        } else {
          persistCache(resolvedDefaultRef.value);
        }
        error.value = themeErrorPresenter.present(caught);
      }
      throw caught;
    } finally {
      if (request === defaultRequest) {
        saving.value = false;
      }
    }
  }

  /** Фиксирует запрос по странице и прежнее значение ключа для отката. */
  function beginPageRequest(pageKey: string): {
    requestGeneration: number;
    request: number;
    previousRef: string | undefined;
  } {
    const request = (pageRequests.get(pageKey) ?? 0) + 1;
    pageRequests.set(pageKey, request);

    return { requestGeneration: generation, request, previousRef: pageThemes.value[pageKey] };
  }

  /** Ответ актуален, если не сменился аккаунт и по ключу нет более нового запроса. */
  function isCurrentPageRequest(pageKey: string, snapshot: { requestGeneration: number; request: number }): boolean {
    return snapshot.requestGeneration === generation && pageRequests.get(pageKey) === snapshot.request;
  }

  /** Возвращает ключ к прежнему значению, только если ответ не устарел. */
  function rollbackPageTheme(
    pageKey: string,
    snapshot: { requestGeneration: number; request: number; previousRef: string | undefined },
  ): void {
    if (!isCurrentPageRequest(pageKey, snapshot)) {
      return;
    }
    const restored = { ...pageThemes.value };
    if (snapshot.previousRef === undefined) {
      delete restored[pageKey];
    } else {
      restored[pageKey] = snapshot.previousRef;
    }
    pageThemes.value = restored;
    persistCache();
  }

  /**
   * Оптимистично назначает тему страницы и откатывает ключ при ошибке.
   * Гонка по одному ключу: ответ старого запроса не отменяет более новый выбор.
   */
  async function setPageTheme(pageKey: string, themeRef: string): Promise<void> {
    const snapshot = beginPageRequest(pageKey);
    pageThemes.value = { ...pageThemes.value, [pageKey]: themeRef };
    saving.value = true;
    error.value = null;
    persistCache();
    try {
      await getThemeApi().setPageTheme(pageKey, themeRef);
    } catch (caught) {
      rollbackPageTheme(pageKey, snapshot);
      if (isCurrentPageRequest(pageKey, snapshot)) {
        error.value = themeErrorPresenter.present(caught);
      }
      throw caught;
    } finally {
      if (isCurrentPageRequest(pageKey, snapshot)) {
        saving.value = false;
      }
    }
  }

  /** Оптимистично снимает переопределение страницы с тем же откатом и защитой от гонок. */
  async function clearPageTheme(pageKey: string): Promise<void> {
    const snapshot = beginPageRequest(pageKey);
    if (pageThemes.value[pageKey] !== undefined) {
      const next = { ...pageThemes.value };
      delete next[pageKey];
      pageThemes.value = next;
    }
    saving.value = true;
    error.value = null;
    persistCache();
    try {
      await getThemeApi().clearPageTheme(pageKey);
    } catch (caught) {
      rollbackPageTheme(pageKey, snapshot);
      if (isCurrentPageRequest(pageKey, snapshot)) {
        error.value = themeErrorPresenter.present(caught);
      }
      throw caught;
    } finally {
      if (isCurrentPageRequest(pageKey, snapshot)) {
        saving.value = false;
      }
    }
  }

  /** Создаёт тему на сервере и только после успеха добавляет её в список и реестр. */
  async function createTheme(title: string, seeds: ThemeSeeds): Promise<UserTheme> {
    const requestGeneration = generation;
    error.value = null;
    saving.value = true;
    try {
      const created = await getThemeApi().createTheme({ title, seeds });
      if (requestGeneration !== generation) {
        return created;
      }
      userThemes.value = [...userThemes.value, created].sort((left, right) => left.id - right.id);
      themeManager.replaceUserThemes(userAppThemes.value);
      persistCache();

      return created;
    } catch (caught) {
      if (requestGeneration === generation) {
        error.value = themeErrorPresenter.present(caught);
      }
      throw caught;
    } finally {
      if (requestGeneration === generation) {
        saving.value = false;
      }
    }
  }

  /** Меняет название и/или seed темы на сервере; локальное состояние меняется только после успеха. */
  async function updateTheme(themeId: number, patch: UserThemePatch): Promise<UserTheme> {
    const requestGeneration = generation;
    error.value = null;
    saving.value = true;
    try {
      const updated = await getThemeApi().updateTheme(themeId, patch);
      if (requestGeneration !== generation) {
        return updated;
      }
      userThemes.value = userThemes.value.map((theme) => (theme.id === themeId ? updated : theme));
      themeManager.replaceUserThemes(userAppThemes.value);
      persistCache();

      return updated;
    } catch (caught) {
      if (requestGeneration === generation) {
        error.value = themeErrorPresenter.present(caught);
      }
      throw caught;
    } finally {
      if (requestGeneration === generation) {
        saving.value = false;
      }
    }
  }

  /**
   * Удаляет тему на сервере, затем чистит default, назначения страниц и кэш.
   * Если удалённая тема была активной в кэше, активным становится resolved default.
   */
  async function deleteTheme(themeId: number): Promise<void> {
    const requestGeneration = generation;
    error.value = null;
    saving.value = true;
    try {
      const deleted = userThemes.value.find((theme) => theme.id === themeId);
      await getThemeApi().deleteTheme(themeId);
      if (requestGeneration !== generation) {
        return;
      }
      userThemes.value = userThemes.value.filter((theme) => theme.id !== themeId);
      if (deleted && defaultThemeRef.value === deleted.ref) {
        defaultThemeRef.value = null;
      }
      if (deleted) {
        pageThemes.value = Object.fromEntries(
          Object.entries(pageThemes.value).filter(([, themeRef]) => themeRef !== deleted.ref),
        );
      }
      themeManager.replaceUserThemes(userAppThemes.value);
      const cachedActiveRef = themeStorage.read(scope.value)?.activeRef;
      const activeRef =
        cachedActiveRef && themeRegistry.has(cachedActiveRef) ? cachedActiveRef : resolvedDefaultRef.value;
      persistCache(activeRef);
    } catch (caught) {
      if (requestGeneration === generation) {
        error.value = themeErrorPresenter.present(caught);
      }
      throw caught;
    } finally {
      if (requestGeneration === generation) {
        saving.value = false;
      }
    }
  }

  /** Повторяет загрузку аккаунта после ошибки; без accountUserId повтора нет. */
  async function retry(): Promise<boolean> {
    if (accountUserId.value === null) {
      return false;
    }

    return loadAccount(accountUserId.value);
  }

  return {
    userThemes,
    defaultThemeRef,
    pageThemes,
    scope,
    accountUserId,
    isAccountLoaded,
    loading,
    saving,
    error,
    userAppThemes,
    availableThemes,
    resolvedDefaultRef,
    canCreateTheme,
    loadAccount,
    clearAccount,
    setDefaultTheme,
    setPageTheme,
    clearPageTheme,
    createTheme,
    updateTheme,
    deleteTheme,
    retry,
  };
});
