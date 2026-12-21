import { getCurrentUserId } from '@/modules/Core/Auth/Mock/mockAuth';
import { THEME_ACCOUNT_LIMITS } from '@/modules/Core/UI/Constant/Theme/Account/THEME_ACCOUNT_LIMITS';
import { BUILTIN_THEMES } from '@/modules/Core/UI/Constant/Theme/Registry/BUILTIN_THEMES';
import { PAGE_KEY_PATTERN } from '@/modules/Core/UI/Constant/Theme/Page/PAGE_KEY_PATTERN';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { NewUserTheme } from '@/modules/Core/UI/Dto/Theme/NewUserTheme';
import type { ThemeAccountState } from '@/modules/Core/UI/Dto/Theme/ThemeAccountState';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { UserTheme } from '@/modules/Core/UI/Dto/Theme/UserTheme';
import type { UserThemePatch } from '@/modules/Core/UI/Dto/Theme/UserThemePatch';
import { themeSeedsValidator } from '@/modules/Core/UI/Service/Instance/themeSeedsValidator';

interface MockAccount {
  themes: UserTheme[];
  defaultThemeRef: string | null;
  pageThemes: Record<string, string>;
}

const USER_THEME_REF = /^user-\d+$/;
const BUILTIN_REFS = new Set(BUILTIN_THEMES.map((theme) => theme.ref));

// Клон seed «gobus»: у фикстурного пользователя есть готовая тема для переименования/удаления.
const FIXTURE_SEEDS: ThemeSeeds = {
  schemaVersion: 1,
  mode: 'light',
  primary: '#6f5119',
  surface: '#f3e8cd',
  secondary: '#4c6029',
  tint: '#e9d9b5',
};

// Детерминированная тёмная фикстура аудита тем: вторая тема пользователя 1.
const FIXTURE_DARK_SEEDS: ThemeSeeds = {
  schemaVersion: 1,
  mode: 'dark',
  primary: '#c792ea',
  surface: '#1b1724',
  secondary: '#82d2ce',
  tint: '#120f19',
};

const LIGHT_FIXTURE_TITLE = 'Моя тема';
const DARK_FIXTURE_TITLE = 'Тёмная тема';
const LIGHT_FIXTURE_ID = 1;
const DARK_FIXTURE_ID = 2;
/** Ref тёмной фикстуры: его ждёт матрица аудита как дефолтную кастомную тему. */
export const MOCK_DARK_THEME_REF = 'user-2';

const accounts = new Map<number, MockAccount>();
let nextThemeId = DARK_FIXTURE_ID + 1;

const now = (): number => Math.floor(Date.now() / 1000);

function createAccount(userId: number): MockAccount {
  if (userId !== 1) {
    return { themes: [], defaultThemeRef: null, pageThemes: {} };
  }
  const timestamp = now();

  return {
    themes: [
      {
        id: LIGHT_FIXTURE_ID,
        ref: `user-${LIGHT_FIXTURE_ID}`,
        title: LIGHT_FIXTURE_TITLE,
        seeds: structuredClone(FIXTURE_SEEDS),
        createdAt: timestamp,
        updatedAt: timestamp,
      },
      {
        id: DARK_FIXTURE_ID,
        ref: MOCK_DARK_THEME_REF,
        title: DARK_FIXTURE_TITLE,
        seeds: structuredClone(FIXTURE_DARK_SEEDS),
        createdAt: timestamp,
        updatedAt: timestamp,
      },
    ],
    defaultThemeRef: null,
    pageThemes: {},
  };
}

function getAccount(): MockAccount {
  const userId = getCurrentUserId();
  let account = accounts.get(userId);
  if (!account) {
    account = createAccount(userId);
    accounts.set(userId, account);
  }

  return account;
}

function normalizeTitle(value: string): string {
  if (typeof value !== 'string') {
    throw new ThemeApiError('THEME_INVALID', 'title: ожидается строка');
  }
  const title = value.trim();
  const length = [...title].length;
  if (length < 1 || length > THEME_ACCOUNT_LIMITS.titleMaxLength) {
    throw new ThemeApiError('THEME_INVALID', 'title: ожидается строка 1..255');
  }

  return title;
}

function assertTitleUnique(account: MockAccount, title: string, exceptId?: number): void {
  if (account.themes.some((theme) => theme.title === title && theme.id !== exceptId)) {
    throw new ThemeApiError('THEME_DUPLICATE', 'Тема с таким названием уже есть');
  }
}

function assertPageKey(pageKey: string): void {
  if (!PAGE_KEY_PATTERN.test(pageKey)) {
    throw new ThemeApiError('THEME_INVALID', 'pageKey: ожидается имя route.name');
  }
}

function assertThemeRef(themeRef: string | null): void {
  if (themeRef === null) {
    return;
  }
  if (BUILTIN_REFS.has(themeRef)) {
    return;
  }
  if (USER_THEME_REF.test(themeRef)) {
    if (!getAccount().themes.some((theme) => theme.ref === themeRef)) {
      throw new ThemeApiError('THEME_NOT_FOUND', 'Тема не найдена');
    }

    return;
  }

  throw new ThemeApiError('THEME_INVALID', 'themeRef: неизвестная ссылка');
}

/** Состояние текущего пользователя копиями: вызывающий не мутирует мок. */
export async function mockGetThemeState(): Promise<ThemeAccountState> {
  const account = getAccount();

  return {
    themes: structuredClone(account.themes),
    defaultThemeRef: account.defaultThemeRef,
    pageThemes: structuredClone(account.pageThemes),
  };
}

export async function mockCreateTheme(data: NewUserTheme): Promise<UserTheme> {
  const account = getAccount();
  const title = normalizeTitle(data.title);
  assertTitleUnique(account, title);
  if (account.themes.length >= THEME_ACCOUNT_LIMITS.maxThemesPerUser) {
    throw new ThemeApiError('THEME_LIMIT', 'Достигнут лимит в 20 тем');
  }
  const seeds = themeSeedsValidator.validate(data.seeds);
  const id = nextThemeId++;
  const timestamp = now();
  const theme: UserTheme = { id, ref: `user-${id}`, title, seeds, createdAt: timestamp, updatedAt: timestamp };
  account.themes.push(theme);

  return structuredClone(theme);
}

export async function mockUpdateTheme(themeId: number, patch: UserThemePatch): Promise<UserTheme> {
  const account = getAccount();
  const theme = account.themes.find((item) => item.id === themeId);
  if (!theme) {
    throw new ThemeApiError('THEME_NOT_FOUND', 'Тема не найдена');
  }
  if (patch.title === undefined && patch.seeds === undefined) {
    throw new ThemeApiError('THEME_INVALID', 'update: пустой patch');
  }
  if (patch.title !== undefined) {
    const title = normalizeTitle(patch.title);
    assertTitleUnique(account, title, themeId);
    theme.title = title;
  }
  if (patch.seeds !== undefined) {
    theme.seeds = themeSeedsValidator.validate(patch.seeds);
  }
  theme.updatedAt = now();

  return structuredClone(theme);
}

export async function mockDeleteTheme(themeId: number): Promise<void> {
  const account = getAccount();
  const theme = account.themes.find((item) => item.id === themeId);
  if (!theme) {
    throw new ThemeApiError('THEME_NOT_FOUND', 'Тема не найдена');
  }
  account.themes = account.themes.filter((item) => item.id !== themeId);
  if (account.defaultThemeRef === theme.ref) {
    account.defaultThemeRef = null;
  }
  for (const pageKey of Object.keys(account.pageThemes)) {
    if (account.pageThemes[pageKey] === theme.ref) {
      delete account.pageThemes[pageKey];
    }
  }
}

export async function mockSetDefaultTheme(themeRef: string | null): Promise<void> {
  assertThemeRef(themeRef);
  getAccount().defaultThemeRef = themeRef;
}

export async function mockSetPageTheme(pageKey: string, themeRef: string): Promise<void> {
  assertPageKey(pageKey);
  assertThemeRef(themeRef);
  getAccount().pageThemes[pageKey] = themeRef;
}

export async function mockClearPageTheme(pageKey: string): Promise<void> {
  assertPageKey(pageKey);
  delete getAccount().pageThemes[pageKey];
}

/** Сбрасывает in-memory состояние к фикстуре: для тестов и beforeEach. */
export function resetMockThemes(): void {
  accounts.clear();
  nextThemeId = DARK_FIXTURE_ID + 1;
}
