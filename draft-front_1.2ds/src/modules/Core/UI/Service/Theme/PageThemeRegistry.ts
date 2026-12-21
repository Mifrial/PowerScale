import { BUILTIN_PAGE_THEME_DEFAULTS } from '@/modules/Core/UI/Constant/Theme/Page/BUILTIN_PAGE_THEME_DEFAULTS';
import { PAGE_GROUP_RULES } from '@/modules/Core/UI/Constant/Theme/Page/PAGE_GROUP_RULES';
import { PAGE_THEME_GROUPS } from '@/modules/Core/UI/Constant/Theme/Page/PAGE_THEME_GROUPS';
import { PAGE_TITLE_EXCEPTIONS } from '@/modules/Core/UI/Constant/Theme/Page/PAGE_TITLE_EXCEPTIONS';
import type { PageRouteRecord } from '@/modules/Core/UI/Dto/Theme/PageRouteRecord';
import type { PageThemeAssignment } from '@/modules/Core/UI/Dto/Theme/PageThemeAssignment';
import type { PageThemeAssignmentGroup } from '@/modules/Core/UI/Dto/Theme/PageThemeAssignmentGroup';
import type { PageThemeEntry } from '@/modules/Core/UI/Dto/Theme/PageThemeEntry';
import type { PageThemeGroup } from '@/modules/Core/UI/Enum/Theme/PageThemeGroup';

const GROUP_ORDER = new Map(PAGE_THEME_GROUPS.map((item, index) => [item.group, index]));

/**
 * Статический реестр страниц для тем: строит записи из маршрутов, даёт подписи,
 * группы и список назначений для профиля. Не зависит от Vue, store и router.
 */
export class PageThemeRegistry {
  private readonly pages = new Map<string, PageThemeEntry>();

  /** Регистрирует именованные не-redirect страницы; дубликат имени игнорируется. */
  register(records: readonly PageRouteRecord[]): void {
    for (const record of records) {
      const name = record.name;
      if (typeof name !== 'string' || record.redirect !== undefined || !record.path) {
        continue;
      }
      if (this.pages.has(name)) {
        console.warn(`[pageTheme] маршрут «${name}» уже зарегистрирован, повторная запись пропущена`);

        continue;
      }
      this.pages.set(name, {
        key: name,
        title: this.titleOf(record, name),
        group: this.groupOf(record.path),
        path: record.path,
      });
    }
  }

  find(pageKey: string): PageThemeEntry | undefined {
    return this.pages.get(pageKey);
  }

  /** Страницы в порядке групп реестра, внутри группы — по подписи. */
  list(): readonly PageThemeEntry[] {
    return [...this.pages.values()].sort((left, right) => {
      const groupDiff = (GROUP_ORDER.get(left.group) ?? 0) - (GROUP_ORDER.get(right.group) ?? 0);

      return groupDiff !== 0 ? groupDiff : left.title.localeCompare(right.title, 'ru');
    });
  }

  /**
   * Список назначений по группам: явные переопределения, страницы со встроенным
   * дефолтом (даже без переопределения) и осиротевшие ключи в «вне реестра».
   */
  groupAssignments(assignments: Readonly<Record<string, string>>): PageThemeAssignmentGroup[] {
    const grouped = new Map<PageThemeGroup, PageThemeAssignment[]>();
    const add = (assignment: PageThemeAssignment, group: PageThemeGroup): void => {
      const items = grouped.get(group) ?? [];
      items.push(assignment);
      grouped.set(group, items);
    };

    for (const [pageKey, themeRef] of Object.entries(assignments)) {
      const page = this.pages.get(pageKey);
      // Собственный ключ: «constructor» не должен вернуть встроенный дефолт из прототипа.
      const builtInThemeRef = this.ownValue(BUILTIN_PAGE_THEME_DEFAULTS, pageKey) ?? null;
      add(
        {
          pageKey,
          pageTitle: page?.title ?? pageKey,
          themeRef: themeRef === '' ? null : themeRef,
          builtInThemeRef,
        },
        page?.group ?? 'unknown',
      );
    }
    for (const [pageKey, builtInThemeRef] of Object.entries(BUILTIN_PAGE_THEME_DEFAULTS)) {
      if (assignments[pageKey] !== undefined) {
        continue;
      }
      const page = this.pages.get(pageKey);
      add({ pageKey, pageTitle: page?.title ?? pageKey, themeRef: null, builtInThemeRef }, page?.group ?? 'unknown');
    }

    return PAGE_THEME_GROUPS.flatMap(({ group, title }) => {
      const items = grouped.get(group);
      if (!items) {
        return [];
      }
      const assignmentsInGroup = [...items].sort((left, right) => left.pageTitle.localeCompare(right.pageTitle, 'ru'));

      return [{ group, title, assignments: assignmentsInGroup }];
    });
  }

  /** Очищает реестр: нужен тестам и повторной регистрации маршрутов. */
  clear(): void {
    this.pages.clear();
  }

  private titleOf(record: PageRouteRecord, name: string): string {
    const metaTitle = typeof record.meta?.title === 'string' ? record.meta.title.trim() : '';
    if (metaTitle) {
      return metaTitle;
    }
    // Собственный ключ: «constructor» не должен вернуть функцию из цепочки прототипов.
    const exception = this.ownValue(PAGE_TITLE_EXCEPTIONS, name);
    if (exception) {
      return exception;
    }
    console.warn(`[pageTheme] у страницы «${name}» нет подписи, используется имя маршрута`);

    return name;
  }

  /** Значение только собственного ключа записи: защита от цепочки прототипов. */
  private ownValue<T>(record: Readonly<Record<string, T>>, key: string): T | undefined {
    return Object.prototype.hasOwnProperty.call(record, key) ? record[key] : undefined;
  }

  private groupOf(path: string): PageThemeGroup {
    for (const rule of PAGE_GROUP_RULES) {
      const matches = rule.prefix === '/' ? path === '/' : path === rule.prefix || path.startsWith(`${rule.prefix}/`);
      if (matches) {
        return rule.group;
      }
    }

    return 'other';
  }
}
