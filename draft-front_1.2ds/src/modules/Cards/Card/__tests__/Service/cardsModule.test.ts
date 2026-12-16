import { describe, it, expect, beforeEach } from 'vitest';
import { registerCardModule } from '@/modules/Cards/Card/init';
import { registerCardSetModule } from '@/modules/Cards/CardSet/init';
import { registerCardDeckModule } from '@/modules/Cards/CardDeck/init';
import { registerCardTableModule } from '@/modules/Cards/CardTable/init';
import { registerCardRulesModule } from '@/modules/Cards/CardRules/init';
import { CARDS_MENU_SECTION } from '@/modules/Cards/Card/Constant/Navigation/CARDS_MENU_SECTION';
import { CARDS_MENU_SECTION_ID } from '@/modules/Cards/Card/Constant/Navigation/CARDS_MENU_SECTION_ID';
import { resetMenuRegistry, getMenuTree, assertMenuTree } from '@/modules/Core/UI/init';
import { getPermissionCategories, getPermissionKeys, resetPermissionRegistries } from '@/modules/Core/User/init';

beforeEach(() => {
  resetMenuRegistry();
  resetPermissionRegistries();
});

describe('модуль Cards/Card и каркас Cards', () => {
  it('регистрирует категорию cards с пятью уникальными действиями и плоскими ключами', () => {
    registerCardModule();
    const categories = getPermissionCategories();
    const cards = categories.find((category) => category.key === 'cards');
    expect(cards).toBeDefined();
    expect(cards?.label).toBe('Карточные столы');
    expect(cards?.actions).toHaveLength(5);
    expect(new Set(cards?.actions.map((action) => action.key)).size).toBe(5);
    expect(cards?.actions.map((action) => action.permissionKey)).toEqual([
      'cardSet.create',
      'cardDeck.create',
      'cardTable.create',
      'cardRuleset.manage',
      'cardRules.manage',
    ]);
    expect(getPermissionKeys()).toEqual([
      'cardSet.create',
      'cardDeck.create',
      'cardTable.create',
      'cardRuleset.manage',
      'cardRules.manage',
    ]);
  });

  it('секция cards пустая и не попадает в дерево меню', () => {
    registerCardModule();
    expect(CARDS_MENU_SECTION).toEqual({
      kind: 'menuSection',
      id: 'cards',
      title: 'Карточные столы',
      icon: 'mdi-cards',
      order: 50,
    });
    expect(CARDS_MENU_SECTION.id).toBe(CARDS_MENU_SECTION_ID);
    expect(getMenuTree().some((node) => node.id === 'cards')).toBe(false);
  });

  it('после регистрации всех пяти модулей дерево меню валидно: есть cardSets и нет пустых секций', () => {
    registerCardModule();
    registerCardSetModule();
    registerCardDeckModule();
    registerCardTableModule();
    registerCardRulesModule();
    expect(() => assertMenuTree()).not.toThrow();
    const cards = getMenuTree().find((node) => node.id === 'cards');
    expect(cards).toBeDefined();
    expect(cards?.kind).toBe('menuSection');
    if (cards?.kind === 'menuSection') {
      expect(cards.children.map((node) => node.id)).toEqual(['cardTables', 'cardDecks', 'cardSets', 'cardRules']);
    }
    expect(() => getMenuTree()).not.toThrow();
  });
});
