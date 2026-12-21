/**
 * Единственный источник списков аудита: страницы, темы, viewport и состояния.
 * Чистые данные и парсеры аргументов; браузер сюда не заходит.
 */

export const DEFAULT_BASE_URL = 'http://powerscale.test.ru:3000';
export const DEFAULT_CHROME = '/usr/bin/google-chrome';
export const DEFAULT_SETTLE_MS = 300;
export const DEFAULT_OUT_ROOT = '/tmp/opencode/theme-audit';

/** Внутренние ключи мока Core/Auth и кэша темы; при их смене падает только инструмент. */
export const MOCK_SESSION_KEYS = {
  userId: 'mock_session_user_id',
  guest: 'mock_session_guest',
};

export const THEME_STORAGE_KEYS = {
  scopePrefix: 'powerscale:theme:',
  lastActive: 'powerscale:theme:last-active',
};

export const BUILTIN_THEME_MODES = {
  fairy: 'light',
  shasui: 'dark',
  'ice-kingdom': 'light',
  gobus: 'light',
  orkhan: 'dark',
  ordinary: 'light',
};

/** Тёмная фикстура пользователя 1 (`Mock/mockThemes.ts`); ref должен быть [a-z0-9-]+. */
export const DEFAULT_CUSTOM_THEME_REF = 'user-2';

/** Путь живого стола: env THEME_AUDIT_CARD_TABLE_PATH или дефолт. */
export const DEFAULT_CARD_TABLE_PATH = '/cards/tables/1';

/** Селекторы лиц карт стола (read-only): задолженность стола фиксируется, но не гейтится. */
export const CARD_TABLE_FACE_SELECTORS = ['.card-tile__face', '.card-tile__back', '.card-tile'];

export const DEFAULT_THEMES = [
  'fairy',
  'shasui',
  'ice-kingdom',
  'gobus',
  'orkhan',
  'ordinary',
  DEFAULT_CUSTOM_THEME_REF,
];

/** Цикл относительного замера `change()`: только встроенные темы одной операции. */
export const STRESS_CYCLE_REFS = ['fairy', 'shasui', 'ice-kingdom', 'gobus', 'orkhan', 'ordinary'];

/**
 * Seed-ы для 20 стресс-тем guest-кэша: копии стартовых seed-ов встроенных тем.
 * Точность к BUILTIN_THEMES не нужна: стресс проверяет число блоков и стоимость,
 * а не конкретную палитру; невалидный seed проявится ошибкой компиляции в прогоне.
 */
export const STRESS_THEME_SEEDS = [
  { schemaVersion: 1, mode: 'light', primary: '#d60069', surface: '#fff7fb', secondary: '#9a46a0', tint: '#fdebf3' },
  { schemaVersion: 1, mode: 'dark', primary: '#ff7ac8', surface: '#201320', secondary: '#b388ff', tint: '#120a11' },
  { schemaVersion: 1, mode: 'light', primary: '#1867c0', surface: '#f0f5fa', secondary: '#2a6f8f', tint: '#fbfdff' },
  { schemaVersion: 1, mode: 'light', primary: '#6f5119', surface: '#f3e8cd', secondary: '#4c6029', tint: '#e9d9b5' },
  { schemaVersion: 1, mode: 'dark', primary: '#8ab4ff', surface: '#141a26', secondary: '#d9b36a', tint: '#0b0f17' },
  { schemaVersion: 1, mode: 'light', primary: '#1867c0', surface: '#fafafa', secondary: '#2b6f9c', tint: '#fcfcfc' },
];

const PAGE = (name, path, extra = {}) => ({ name, path, ...extra });

/** Обязательное ядро: 12 страниц, по одной на раскладку/модуль. */
export const CORE_PAGES = [
  PAGE('Home', '/'),
  PAGE('Messenger', '/messenger'),
  PAGE('Notes', '/notes'),
  PAGE('Characters', '/characters'),
  PAGE('Games', '/games'),
  PAGE('Scenes', '/scenes'),
  PAGE('Maps', '/maps'),
  PAGE('CardSets', '/cards/sets'),
  PAGE('CardTables', '/cards/tables'),
  PAGE('CardTable', DEFAULT_CARD_TABLE_PATH),
  PAGE('UserProfile', '/users/1'),
  PAGE('Spaces', '/spaces'),
];

/** Расширение: страницы с отдельными правами и standalone-раскладками. */
export const EXTRA_PAGES = [
  PAGE('BestiaryPacks', '/bestiary'),
  PAGE('LoreWorlds', '/lore'),
  PAGE('Users', '/users'),
  PAGE('Logs', '/admin/logs', { mockUser: 2 }),
  PAGE('Login', '/login', { mockUser: 'guest' }),
  PAGE('NotFound', '/404', { mockUser: 'guest' }),
];

export const ALL_PAGES = [...CORE_PAGES, ...EXTRA_PAGES];

/**
 * Состояния-диалоги: отдельные записи матрицы на странице профиля.
 * Кнопка ищется по тексту; недоступность фиксируется пропуском, а не молчанием.
 */
export const CORE_STATES = [
  { page: 'UserProfile', state: 'theme-editor', buttonText: 'Создать тему' },
  { page: 'UserProfile', state: 'theme-gallery', buttonText: 'Галерея темы' },
];

export const VIEWPORTS = {
  desktop: { width: 1440, height: 900 },
  mobile: { width: 390, height: 844 },
};

export const DEFAULT_VIEWPORTS = ['desktop', 'mobile'];

const THEME_REF = /^[a-z0-9-]+$/;

export function parseThemesArg(value) {
  if (value === undefined || value === null) return [...DEFAULT_THEMES];
  const refs = String(value)
    .split(',')
    .map((item) => item.trim())
    .filter(Boolean);
  if (refs.length === 0) throw new Error('--themes: пустой список');
  for (const ref of refs) {
    if (!THEME_REF.test(ref)) throw new Error(`--themes: недопустимый ref «${ref}» (ожидается [a-z0-9-]+)`);
  }
  const unique = [...new Set(refs)];
  if (unique.length !== refs.length) throw new Error('--themes: тема указана дважды');

  return unique;
}

export function parsePagesArg(value) {
  if (value === undefined || value === null || value === 'core') return [...CORE_PAGES];
  if (value === 'all') return [...ALL_PAGES];
  const names = String(value)
    .split(',')
    .map((item) => item.trim())
    .filter(Boolean);
  if (names.length === 0) throw new Error('--pages: пустой список');
  if (new Set(names).size !== names.length) throw new Error('--pages: страница указана дважды');

  return names.map((name) => {
    const page = ALL_PAGES.find((item) => item.name === name);
    if (!page)
      throw new Error(
        `--pages: неизвестная страница «${name}»; известны: ${ALL_PAGES.map((item) => item.name).join(', ')}`,
      );

    return page;
  });
}

export function parseViewportsArg(value) {
  if (value === undefined || value === null) return [...DEFAULT_VIEWPORTS];
  if (value === 'all') return Object.keys(VIEWPORTS);
  const names = String(value)
    .split(',')
    .map((item) => item.trim())
    .filter(Boolean);
  if (names.length === 0) throw new Error('--viewports: пустой список');

  return [...new Set(names)].map((name) => {
    if (!(name in VIEWPORTS)) {
      throw new Error(`--viewports: неизвестный viewport «${name}»; известны: ${Object.keys(VIEWPORTS).join(', ')}`);
    }

    return name;
  });
}

/** Явный mockUser страницы сильнее --mock-user; default 1. */
export function resolveMockUser(page, defaultMockUser = 1) {
  return page.mockUser ?? defaultMockUser;
}

export function parseMockUserArg(value) {
  if (value === undefined || value === null) return 1;
  if (value === 'guest') return 'guest';
  const id = Number(value);
  if (!Number.isInteger(id) || id <= 0) throw new Error(`--mock-user: ожидается 1, 2 или guest, получено «${value}»`);

  return id;
}
