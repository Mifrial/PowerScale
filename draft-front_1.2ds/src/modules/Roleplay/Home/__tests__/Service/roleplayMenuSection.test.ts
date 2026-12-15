import { describe, expect, it, beforeEach } from 'vitest';
import { resetPermissionRegistries } from '@/modules/Core/User/init';
import { getMenuTree, registerMenuItem, registerMenuSection, resetMenuRegistry } from '@/modules/Core/UI/init';
import type { MenuTreeNode } from '@/modules/Core/UI/Dto/Navigation/MenuTreeNode';
import { ADMINISTRATION_MENU_SECTION } from '@/modules/Core/User/Constant/Navigation/ADMINISTRATION_MENU_SECTION';
import { ADMINISTRATION_MENU_SECTION_ID } from '@/modules/Core/User/Constant/Navigation/ADMINISTRATION_MENU_SECTION_ID';
import { USERS_MENU_ITEM } from '@/modules/Core/User/Constant/Navigation/USERS_MENU_ITEM';
import { MESSENGER_MENU_ITEM } from '@/modules/Messages/Chat/Constant/Navigation/MESSENGER_MENU_ITEM';
import { NOTES_MENU_ITEM } from '@/modules/Messages/Notes/Constant/Navigation/NOTES_MENU_ITEM';
import { NOTIFICATIONS_MENU_ITEM } from '@/modules/Messages/Notifications/Constant/Navigation/NOTIFICATIONS_MENU_ITEM';
import { BESTIARY_MENU_ITEM } from '@/modules/Roleplay/Bestiary/Constant/Navigation/BESTIARY_MENU_ITEM';
import { CHARACTERS_MENU_ITEM } from '@/modules/Roleplay/Character/Constant/Navigation/CHARACTERS_MENU_ITEM';
import { GAMES_MENU_ITEM } from '@/modules/Roleplay/Game/Constant/Navigation/GAMES_MENU_ITEM';
import { registerHomeModule } from '@/modules/Roleplay/Home/init';
import { ROLEPLAY_MENU_SECTION_ID } from '@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID';
import { KEYWORDS_MENU_ITEM } from '@/modules/Roleplay/Keyword/Constant/Navigation/KEYWORDS_MENU_ITEM';
import { LORE_MENU_ITEM } from '@/modules/Roleplay/Lore/Constant/Navigation/LORE_MENU_ITEM';
import { MAPS_MENU_ITEM } from '@/modules/Roleplay/Map/Constant/Navigation/MAPS_MENU_ITEM';
import { MECHANICS_MENU_ITEM } from '@/modules/Roleplay/Mechanic/Constant/Navigation/MECHANICS_MENU_ITEM';
import { SPACES_MENU_ITEM } from '@/modules/Roleplay/RuleSpace/Constant/Navigation/SPACES_MENU_ITEM';
import { SCENES_MENU_ITEM } from '@/modules/Roleplay/Scene/Constant/Navigation/SCENES_MENU_ITEM';
import { STANDEES_MENU_ITEM } from '@/modules/Roleplay/Standee/Constant/Navigation/STANDEES_MENU_ITEM';

const roleplayMenuItems = [
  SPACES_MENU_ITEM,
  LORE_MENU_ITEM,
  BESTIARY_MENU_ITEM,
  CHARACTERS_MENU_ITEM,
  MAPS_MENU_ITEM,
  SCENES_MENU_ITEM,
  GAMES_MENU_ITEM,
];

const adminRoleplayMenuItems = [KEYWORDS_MENU_ITEM, MECHANICS_MENU_ITEM, STANDEES_MENU_ITEM];

function rootIds(tree: MenuTreeNode[]): string[] {
  return tree.map((node) => node.id);
}

function sectionChildren(tree: MenuTreeNode[], sectionId: string): MenuTreeNode[] {
  const section = tree.find((node) => node.id === sectionId);
  if (!section || section.kind !== 'menuSection') {
    throw new Error(`Секция «${sectionId}» не найдена`);
  }

  return section.children;
}

function registerRoleplayItems(): void {
  registerHomeModule();
  for (const menuItem of roleplayMenuItems) {
    registerMenuItem(menuItem);
  }
}

describe('секция меню «Ролевые игры»', () => {
  beforeEach(() => {
    resetPermissionRegistries();
    resetMenuRegistry();
  });

  it('пустая секция не попадает в дерево', () => {
    registerHomeModule();
    const tree = getMenuTree();
    expect(rootIds(tree)).toEqual(['home']);
    expect(tree.some((node) => node.id === ROLEPLAY_MENU_SECTION_ID)).toBe(false);
  });

  it('секция и состав пунктов Roleplay', () => {
    registerRoleplayItems();
    const tree = getMenuTree();
    expect(rootIds(tree)).toEqual(['home', ROLEPLAY_MENU_SECTION_ID]);
    const section = tree.find((node) => node.id === ROLEPLAY_MENU_SECTION_ID);
    if (!section || section.kind !== 'menuSection') throw new Error('expected roleplay section');
    expect(section.title).toBe('Ролевые игры');
    expect(section.icon).toBe('mdi-dice-multiple');
    expect(section.order).toBe(40);
    expect(section.children.map((node) => node.id)).toEqual([
      'spaces',
      'lore',
      'bestiary',
      'characters',
      'maps',
      'scenes',
      'games',
    ]);
    expect(section.children.map((node) => (node.kind === 'menuItem' ? node.to : null))).toEqual([
      '/spaces',
      '/lore',
      '/bestiary',
      '/characters',
      '/maps',
      '/scenes',
      '/games',
    ]);
    expect(section.children.some((node) => node.id === 'home')).toBe(false);
  });

  it('полный корневой состав и порядок', () => {
    registerMenuSection(ADMINISTRATION_MENU_SECTION);
    registerMenuItem(MESSENGER_MENU_ITEM);
    registerMenuItem(NOTES_MENU_ITEM);
    registerMenuItem(NOTIFICATIONS_MENU_ITEM);
    registerMenuItem(USERS_MENU_ITEM);
    registerRoleplayItems();
    for (const menuItem of adminRoleplayMenuItems) {
      registerMenuItem(menuItem);
    }
    const tree = getMenuTree();
    expect(rootIds(tree)).toEqual([
      'home',
      'messenger',
      'notes',
      'notifications',
      ROLEPLAY_MENU_SECTION_ID,
      'users',
      'administration',
    ]);
    expect(sectionChildren(tree, ROLEPLAY_MENU_SECTION_ID).map((node) => node.id)).toEqual([
      'spaces',
      'lore',
      'bestiary',
      'characters',
      'maps',
      'scenes',
      'games',
    ]);
    expect(sectionChildren(tree, ADMINISTRATION_MENU_SECTION_ID).map((node) => node.id)).toEqual([
      'keywords',
      'mechanics',
      'standees',
    ]);
  });

  it('админ-пункты Roleplay остаются в «Администрировании»', () => {
    registerMenuSection(ADMINISTRATION_MENU_SECTION);
    registerRoleplayItems();
    for (const menuItem of adminRoleplayMenuItems) {
      registerMenuItem(menuItem);
    }
    for (const menuItem of adminRoleplayMenuItems) {
      expect(menuItem.sectionId).toBe(ADMINISTRATION_MENU_SECTION_ID);
      expect(menuItem.sectionId).not.toBe(ROLEPLAY_MENU_SECTION_ID);
    }
    const tree = getMenuTree();
    const administrationIds = sectionChildren(tree, ADMINISTRATION_MENU_SECTION_ID).map((node) => node.id);
    const roleplayIds = sectionChildren(tree, ROLEPLAY_MENU_SECTION_ID).map((node) => node.id);
    for (const menuItem of adminRoleplayMenuItems) {
      expect(administrationIds).toContain(menuItem.id);
      expect(roleplayIds).not.toContain(menuItem.id);
    }
  });
});
