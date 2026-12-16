import { describe, it, expect, beforeEach } from 'vitest';
import type { User } from '@/modules/Core/User/Dto/User';
import { resetPermissionRegistries, getAdminSections } from '@/modules/Core/User/init';
import { registerUserModule } from '@/modules/Core/User/init';
import { applyMenuContributions, assertMenuTree, getMenuTree, resetMenuRegistry } from '@/modules/Core/UI/init';
import { registerCardModule } from '@/modules/Cards/Card/init';
import { registerCardSetModule } from '@/modules/Cards/CardSet/init';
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

describe('CardSet и админ-вклад манифеста в меню', () => {
  it('пункт cardSets появляется только после registerCardSetModule и ведёт на маршрут', () => {
    registerCardModule();
    expect(getMenuTree().some((node) => node.id === 'cards')).toBe(false);
    registerCardSetModule();
    const section = getMenuTree().find((node) => node.id === 'cards');
    expect(section?.kind).toBe('menuSection');
    if (section?.kind === 'menuSection') {
      expect(section.children.map((node) => node.id)).toEqual(['cardSets']);
      const item = section.children[0];
      expect(item?.kind).toBe('menuItem');
      if (item?.kind === 'menuItem') {
        expect(item.to).toBe('/cards/sets');
      }
    }
    expect(moduleChildren.some((route) => route.path === 'cards/sets')).toBe(true);
    expect(() => assertMenuTree()).not.toThrow();
  });

  it('вклад cardRulesets в administration только при cardRuleset.manage/bypass и без дубля секции', () => {
    registerUserModule();
    expect(getAdminSections().some((section) => section.id === 'cardRulesets')).toBe(false);
    registerCardModule();
    const cardSections = getAdminSections().filter((section) => section.id === 'cardRulesets');
    expect(cardSections).toHaveLength(1);
    expect(cardSections[0]?.permission).toBe('cardRuleset.manage');

    applyMenuContributions(user([], false));
    expect(
      getMenuTree()
        .flatMap((node) => (node.kind === 'menuSection' ? node.children : []))
        .some((node) => node.id === 'cardRulesets'),
    ).toBe(false);

    applyMenuContributions(user(['cardRuleset.manage'], false));
    const administration = getMenuTree().find((node) => node.id === 'administration');
    expect(administration?.kind).toBe('menuSection');
    if (administration?.kind === 'menuSection') {
      expect(administration.children.filter((node) => node.id === 'cardRulesets')).toHaveLength(1);
    }

    applyMenuContributions(user([], true));
    const bypassTree = getMenuTree();
    expect(
      bypassTree.filter((node) => node.kind === 'menuSection').filter((node) => node.id === 'administration'),
    ).toHaveLength(1);
    expect(() => assertMenuTree()).not.toThrow();
  });
});
