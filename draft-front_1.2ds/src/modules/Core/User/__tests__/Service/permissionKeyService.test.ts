import { describe, it, expect, beforeEach } from 'vitest';
import { PermissionKeyService } from '@/modules/Core/User/Service/PermissionKeyService';
import { CARDS_PERMISSION_CATEGORY } from '@/modules/Cards/Card/Constant/Permission/CARDS_PERMISSION_CATEGORY';
import {
  registerPermissionCategory,
  getPermissionCategories,
  getPermissionKeys,
  resetPermissionRegistries,
} from '@/modules/Core/User/init';
import type { PermissionCategory } from '@/modules/Core/User/Interface/PermissionCategory';

const service = new PermissionKeyService();

beforeEach(() => {
  resetPermissionRegistries();
});

describe('PermissionKeyService', () => {
  it('getPermissionKey возвращает override действия или fallback category.action', () => {
    const category: PermissionCategory = {
      key: 'user',
      label: 'Пользователи',
      actions: [
        { key: 'view', label: 'Просмотр' },
        { key: 'custom', permissionKey: 'user.custom.key', label: 'Особое' },
      ],
    };
    expect(service.getPermissionKey(category, category.actions[0]!)).toBe('user.view');
    expect(service.getPermissionKey(category, category.actions[1]!)).toBe('user.custom.key');
  });

  it('buildColumns собирает уникальные колонки по action.key в порядке первого появления', () => {
    const first: PermissionCategory = {
      key: 'one',
      label: 'Первая',
      actions: [
        { key: 'view', label: 'Просмотр' },
        { key: 'edit', label: 'Правка' },
      ],
    };
    const second: PermissionCategory = {
      key: 'two',
      label: 'Вторая',
      actions: [
        { key: 'edit', label: 'Другая подпись' },
        { key: 'create', label: 'Создание' },
      ],
    };
    const columns = service.buildColumns([first, second]);
    expect(columns.map((column) => column.key)).toEqual(['view', 'edit', 'create']);
    expect(columns[1]).toBe(first.actions[1]);
    expect(service.findAction(second, 'edit')).toBe(second.actions[0]);
    expect(service.findAction(second, 'missing')).toBeNull();
  });

  it('действия Cards имеют уникальные key и плоские permissionKey', () => {
    const category = CARDS_PERMISSION_CATEGORY;
    const actionKeys = category.actions.map((action) => action.key);
    expect(new Set(actionKeys).size).toBe(5);
    expect(category.actions.map((action) => action.permissionKey)).toEqual([
      'cardSet.create',
      'cardDeck.create',
      'cardTable.create',
      'cardRuleset.manage',
      'cardRules.manage',
    ]);
    for (const action of category.actions) {
      expect(service.getPermissionKey(category, action)).toBe(action.permissionKey);
      expect(service.getPermissionKey(category, action)).not.toContain(`${category.key}.${action.key}`);
    }
  });

  it('колонки не склеивают действия с одинаковой подписью и включают все пять действий Cards', () => {
    const other: PermissionCategory = {
      key: 'other',
      label: 'Другая',
      actions: [
        { key: 'cardSetCreate', label: 'Создание наборов карт' },
        { key: 'view', label: 'Просмотр' },
      ],
    };
    const columns = service.buildColumns([CARDS_PERMISSION_CATEGORY, other]);
    expect(columns).toHaveLength(6);
    expect(columns.map((column) => column.key)).toEqual([
      'cardSetCreate',
      'cardDeckCreate',
      'cardTableCreate',
      'cardRulesetManage',
      'cardRulesManage',
      'view',
    ]);
  });

  it('getPermissionKeys с Cards даёт ровно пять плоских ключей, старые категории не меняются', () => {
    registerPermissionCategory({
      key: 'user',
      label: 'Пользователи',
      actions: [
        { key: 'view', label: 'Просмотр' },
        { key: 'edit', label: 'Редактирование' },
      ],
    });
    registerPermissionCategory(CARDS_PERMISSION_CATEGORY);
    const columns = service.buildColumns(getPermissionCategories());
    expect(columns).toHaveLength(7);
    expect(service.findAction(CARDS_PERMISSION_CATEGORY, 'cardTableCreate')?.permissionKey).toBe('cardTable.create');
    expect(getPermissionKeys()).toEqual([
      'user.view',
      'user.edit',
      'cardSet.create',
      'cardDeck.create',
      'cardTable.create',
      'cardRuleset.manage',
      'cardRules.manage',
    ]);
  });

  it('семантика isChecked/toggle использует permissionKey, а не склейку', () => {
    const category = CARDS_PERMISSION_CATEGORY;
    const action = category.actions[0]!;
    const permissionKey = service.getPermissionKey(category, action);
    const modelValue = [`${category.key}.${action.key}`];
    expect(modelValue.includes(permissionKey)).toBe(false);
    const next = [...modelValue, permissionKey];
    expect(next.includes(permissionKey)).toBe(true);

    const oldCategory: PermissionCategory = {
      key: 'user',
      label: 'Пользователи',
      actions: [{ key: 'view', label: 'Просмотр' }],
    };
    expect(service.getPermissionKey(oldCategory, oldCategory.actions[0]!)).toBe('user.view');
  });
});
