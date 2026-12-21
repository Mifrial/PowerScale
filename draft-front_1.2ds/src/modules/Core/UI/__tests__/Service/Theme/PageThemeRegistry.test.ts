import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PAGE_KEY_PATTERN } from '@/modules/Core/UI/Constant/Theme/Page/PAGE_KEY_PATTERN';
import { PAGE_THEME_GROUPS } from '@/modules/Core/UI/Constant/Theme/Page/PAGE_THEME_GROUPS';
import { PAGE_TITLE_EXCEPTIONS } from '@/modules/Core/UI/Constant/Theme/Page/PAGE_TITLE_EXCEPTIONS';
import type { PageRouteRecord } from '@/modules/Core/UI/Dto/Theme/PageRouteRecord';
import type { PageThemeEntry } from '@/modules/Core/UI/Dto/Theme/PageThemeEntry';
import { PageThemeRegistry } from '@/modules/Core/UI/Service/Theme/PageThemeRegistry';
import { getPageRouteRecords } from '@/router/__tests__/pageRouteFixtures';

function titleOf(record: PageRouteRecord | undefined): string | undefined {
  const title = record?.meta?.title;

  return typeof title === 'string' && title.trim() ? title.trim() : undefined;
}

function isPageRecord(record: PageRouteRecord): boolean {
  return typeof record.name === 'string' && record.redirect === undefined && Boolean(record.path);
}

describe('PageThemeRegistry', () => {
  let registry: PageThemeRegistry;
  let records: PageRouteRecord[];

  beforeEach(() => {
    registry = new PageThemeRegistry();
    records = getPageRouteRecords();
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('регистрирует все именованные не-redirect страницы и не оставляет группу other', () => {
    vi.spyOn(console, 'warn').mockImplementation(() => {});
    registry.register(records);

    const pages = records.filter(isPageRecord);
    expect(pages.length).toBeGreaterThan(0);
    for (const record of pages) {
      expect(registry.find(record.name as string), String(record.name)).toBeDefined();
    }
    expect(registry.list()).toHaveLength(pages.length);
    expect(new Set(registry.list().map((page) => page.key)).size).toBe(pages.length);
    expect(registry.list().every((page) => page.group !== 'other')).toBe(true);
    expect(console.warn).not.toHaveBeenCalled();
  });

  it('meta.title побеждает исключение, а исключения заведены ровно для страниц без своего title', () => {
    vi.spyOn(console, 'warn').mockImplementation(() => {});
    registry.register(records);

    for (const [name, title] of Object.entries(PAGE_TITLE_EXCEPTIONS)) {
      const record = records.find((item) => item.name === name);
      expect(record, name).toBeDefined();
      expect(titleOf(record), name).toBeUndefined();
      expect(registry.find(name)?.title, name).toBe(title);
    }
    const withoutOwnTitle = records
      .filter(isPageRecord)
      .filter((record) => titleOf(record) === undefined)
      .map((record) => record.name as string)
      .sort();
    expect(withoutOwnTitle).toEqual(Object.keys(PAGE_TITLE_EXCEPTIONS).sort());

    registry.clear();
    registry.register([{ name: 'Admin', path: '/admin', meta: { title: '  Своё  ' } }]);
    expect(registry.find('Admin')?.title).toBe('Своё');
    expect(console.warn).not.toHaveBeenCalled();
  });

  it('все имена маршрутов соответствуют формату ключа страницы бэкенда', () => {
    for (const record of records) {
      if (typeof record.name === 'string') {
        expect(PAGE_KEY_PATTERN.test(record.name), record.name).toBe(true);
      }
    }
  });

  it('CardTable зарегистрирован в группе cards, SceneFxLab (DEV) — в scenes', () => {
    registry.register(records);

    expect(registry.find('CardTable')).toMatchObject({ group: 'cards', path: '/cards/tables/:tableId' });
    if (import.meta.env.DEV) {
      expect(registry.find('SceneFxLab')).toMatchObject({ group: 'scenes' });
    }
  });

  it('дубликат имени, символ, redirect, безымянная запись и пустой путь игнорируются', () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
    registry.register([
      { name: 'Home', path: '/first', meta: { title: 'Первый' } },
      { name: 'Home', path: '/second', meta: { title: 'Второй' } },
      { name: Symbol('symbol'), path: '/symbol' },
      { name: 'Redirected', path: '/redirected', redirect: '/404' },
      { path: '/unnamed' },
      { name: 'EmptyPath', path: '' },
    ]);

    expect(registry.list()).toHaveLength(1);
    expect(registry.find('Home')).toMatchObject({ path: '/first', title: 'Первый' });
    expect(registry.find('Redirected')).toBeUndefined();
    expect(registry.find('EmptyPath')).toBeUndefined();
    expect(warn).toHaveBeenCalledTimes(1);
  });

  it.each([
    ['/admin/card-rulesets', 'cards'],
    ['/admin/card-rulesets/3/edit', 'cards'],
    ['/admin/card-guide', 'cards'],
    ['/admin/notification-templates', 'messages'],
    ['/admin/groups', 'users'],
    ['/admin/keywords', 'rules'],
    ['/admin/mechanics/2/edit', 'rules'],
    ['/admin/standees', 'standees'],
    ['/admin/files', 'admin'],
    ['/admin', 'admin'],
    ['/cards/sets', 'cards'],
    ['/games/1', 'games'],
    ['/characters', 'characters'],
    ['/bestiary', 'bestiary'],
    ['/lore', 'lore'],
    ['/maps', 'maps'],
    ['/scenes-fx-lab', 'scenes'],
    ['/scenes/1', 'scenes'],
    ['/standees/1/edit', 'standees'],
    ['/spaces', 'spaces'],
    ['/space/code/draft', 'spaces'],
    ['/messenger', 'messages'],
    ['/notes', 'messages'],
    ['/notifications', 'messages'],
    ['/users/1', 'users'],
    ['/login', 'auth'],
    ['/register', 'auth'],
    ['/forgot-password', 'auth'],
    ['/reset-password', 'auth'],
    ['/404', 'system'],
    ['/', 'home'],
    ['/cardsfoo', 'other'],
    ['/unknown-section', 'other'],
  ] as const)('путь %s попадает в группу %s', (path, group) => {
    const local = new PageThemeRegistry();
    local.register([{ name: 'Probe', path }]);

    expect(local.find('Probe')?.group).toBe(group);
  });

  it('список страниц идёт в порядке групп реестра и по подписи внутри группы', () => {
    registry.register(records);
    const groupOrder = new Map<string, number>(PAGE_THEME_GROUPS.map((item, index) => [item.group, index]));
    const indexes = registry.list().map((page) => groupOrder.get(page.group) ?? 0);
    expect(indexes).toEqual([...indexes].sort((left, right) => left - right));
    const groupTitles = registry
      .list()
      .filter((page) => page.group === 'cards')
      .map((page) => page.title);
    expect(groupTitles).toEqual([...groupTitles].sort((left, right) => left.localeCompare(right, 'ru')));
  });

  describe('groupAssignments', () => {
    beforeEach(() => {
      registry.register(records);
    });

    it('отдаёт группы в порядке реестра, с подписями и без выдуманных строк', () => {
      const groups = registry.groupAssignments({ Users: 'gobus', Home: 'shasui', CardTable: 'ice-kingdom' });

      expect(groups.map((group) => group.group)).toEqual(['home', 'cards', 'users']);
      expect(groups[0]?.title).toBe('Главная');
      expect(groups[0]?.assignments).toEqual([
        { pageKey: 'Home', pageTitle: 'Главная', themeRef: 'shasui', builtInThemeRef: null },
      ]);
      expect(groups[1]?.assignments).toEqual([
        { pageKey: 'CardTable', pageTitle: 'Стол', themeRef: 'ice-kingdom', builtInThemeRef: 'orkhan' },
      ]);
    });

    it('CardTable показывается без переопределения со встроенным дефолтом', () => {
      const groups = registry.groupAssignments({});

      expect(groups).toHaveLength(1);
      expect(groups[0]?.group).toBe('cards');
      expect(groups[0]?.assignments).toEqual([
        { pageKey: 'CardTable', pageTitle: 'Стол', themeRef: null, builtInThemeRef: 'orkhan' },
      ]);
    });

    it('осиротевший ключ попадает в unknown с подписью-ключом', () => {
      const groups = registry.groupAssignments({ GhostPage: 'gobus' });
      const unknown = groups.find((group) => group.group === 'unknown');

      expect(unknown?.title).toBe('Страницы вне реестра');
      expect(unknown?.assignments).toEqual([
        { pageKey: 'GhostPage', pageTitle: 'GhostPage', themeRef: 'gobus', builtInThemeRef: null },
      ]);
    });

    it('ключи прототипа не дают подпись или встроенный дефолт', () => {
      vi.spyOn(console, 'warn').mockImplementation(() => {});
      registry.register([{ name: 'constructor', path: '/proto' }]);
      expect(registry.find('constructor')?.title).toBe('constructor');

      const groups = registry.groupAssignments({ constructor: 'gobus' });
      const row = groups.flatMap((group) => group.assignments).find((item) => item.pageKey === 'constructor');
      expect(row?.builtInThemeRef).toBeNull();
    });

    it('сброс убирает строку, clear очищает реестр', () => {
      expect(registry.groupAssignments({ Home: 'gobus' }).some((group) => group.group === 'home')).toBe(true);
      expect(registry.groupAssignments({}).some((group) => group.group === 'home')).toBe(false);

      registry.clear();
      const entries: readonly PageThemeEntry[] = registry.list();
      expect(entries).toEqual([]);
      expect(registry.find('Home')).toBeUndefined();
    });
  });
});
