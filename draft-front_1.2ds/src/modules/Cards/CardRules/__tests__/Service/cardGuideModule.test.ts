import { describe, it, expect, beforeEach } from 'vitest';
import type { User } from '@/modules/Core/User/Dto/User';
import { applyMenuContributions, assertMenuTree, getMenuTree, resetMenuRegistry } from '@/modules/Core/UI/init';
import { getAdminSections, registerUserModule, resetPermissionRegistries } from '@/modules/Core/User/init';
import { registerCardModule } from '@/modules/Cards/Card/init';
import * as CardRulesInit from '@/modules/Cards/CardRules/init';
import {
  registerCardGuidesAdminApi,
  registerCardGuidesApi,
  getCardGuidesAdminApi,
  getCardGuidesApi,
  registerCardRulesModule,
} from '@/modules/Cards/CardRules/init';
import type { ICardGuidesApi } from '@/modules/Cards/CardRules/Interface/ICardGuidesApi';
import type { ICardGuidesAdminApi } from '@/modules/Cards/CardRules/Interface/ICardGuidesAdminApi';
import { CardGuideViewService } from '@/modules/Cards/CardRules/Service/CardGuideViewService';
import { moduleChildren } from '@/router/moduleRoutes';

const user = (permissions: string[], bypass = false): User => ({
  id: 1,
  name: 'U',
  login: 'u',
  email: null,
  groups: [],
  registered: 0,
  active: true,
  permissions,
  bypass,
});

beforeEach(() => {
  resetMenuRegistry();
  resetPermissionRegistries();
});

describe('CardRules модуль: меню, маршруты, вклад и фасады', () => {
  it('пункт cardRules появляется только после регистрации, с order 40 и маршрутом /cards/rules', () => {
    registerCardModule();
    expect(getMenuTree().some((node) => node.id === 'cards')).toBe(false);
    registerCardRulesModule();
    const section = getMenuTree().find((node) => node.id === 'cards');
    expect(section?.kind).toBe('menuSection');
    if (section?.kind === 'menuSection') {
      expect(section.children.map((node) => node.id)).toEqual(['cardRules']);
      const item = section.children[0];
      expect(item?.kind).toBe('menuItem');
      if (item?.kind === 'menuItem') {
        expect(item.to).toBe('/cards/rules');
        expect(item.order).toBe(40);
        expect(item.title).toBe('Правила игр');
      }
    }
    const route = moduleChildren.find((entry) => entry.name === 'CardRules');
    expect(route?.path).toBe('cards/rules');
    expect(route?.meta?.guestAllowed).toBe(true);
    expect(typeof route?.meta?.crumb).toBe('function');
    expect(() => assertMenuTree()).not.toThrow();
  });

  it('админ-вклад cardRulesAdmin в administration только при cardRules.manage/bypass, без дубля секции', () => {
    registerUserModule();
    registerCardModule();
    expect(getAdminSections().some((section) => section.id === 'cardRulesAdmin')).toBe(false);
    registerCardRulesModule();
    const sections = getAdminSections().filter((section) => section.id === 'cardRulesAdmin');
    expect(sections).toHaveLength(1);
    expect(sections[0]?.permission).toBe('cardRules.manage');

    applyMenuContributions(user([], false));
    expect(
      getMenuTree()
        .flatMap((node) => (node.kind === 'menuSection' ? node.children : []))
        .some((node) => node.id === 'cardRulesAdmin'),
    ).toBe(false);

    applyMenuContributions(user(['cardRules.manage'], false));
    const administration = getMenuTree().find((node) => node.id === 'administration');
    expect(administration?.kind).toBe('menuSection');
    if (administration?.kind === 'menuSection') {
      const items = administration.children.filter((node) => node.id === 'cardRulesAdmin');
      expect(items).toHaveLength(1);
      expect(items[0]?.kind).toBe('menuItem');
      if (items[0]?.kind === 'menuItem') {
        expect(items[0].to).toBe('/admin/card-guide');
        expect(items[0].order).toBe(65);
      }
    }

    applyMenuContributions(user([], true));
    const adminSections = getMenuTree()
      .filter((node) => node.kind === 'menuSection')
      .filter((node) => node.id === 'administration');
    expect(adminSections).toHaveLength(1);
    expect(() => assertMenuTree()).not.toThrow();
  });

  it('маршрут /admin/card-guide в cardsAdminChildren с requiresAny и crumb', () => {
    const adminRoot = moduleChildren.find((route) => route.path === 'admin');
    const admin = adminRoot?.children?.find((route) => route.path === 'card-guide');
    expect(admin?.meta?.requiresAny).toEqual(['cardRules.manage']);
    expect(typeof admin?.meta?.crumb).toBe('function');
    expect(admin?.children?.[0]?.name).toBe('CardGuideAdmin');
    expect(admin?.children?.[0]?.meta?.title).toBe('Редактор правил игр');
  });

  it('публичные фасады, страницы и транспорт экспортированы; RuleBook отсутствует', () => {
    expect(CardRulesInit.CardGuidePage).toBeDefined();
    expect(CardRulesInit.CardGuideAdminPage).toBeDefined();
    expect(typeof CardRulesInit.registerCardRulesModule).toBe('function');
    expect('RuleBook' in CardRulesInit).toBe(false);
    expect('RuleBookPage' in CardRulesInit).toBe(false);

    const guidesApi = { getSections: async () => [] } as unknown as ICardGuidesApi;
    registerCardGuidesApi(guidesApi);
    expect(getCardGuidesApi()).toBe(guidesApi);
    const adminApi = {} as ICardGuidesAdminApi;
    registerCardGuidesAdminApi(adminApi);
    expect(getCardGuidesAdminApi()).toBe(adminApi);
    expect(new CardGuideViewService().anchor(5)).toBe('section-5');
  });
});
