import type { PermissionCategory } from '@/modules/Core/User/Interface/PermissionCategory';

export const CARDS_PERMISSION_CATEGORY: PermissionCategory = {
  key: 'cards',
  label: 'Карточные столы',
  actions: [
    { key: 'cardSetCreate', permissionKey: 'cardSet.create', label: 'Создание наборов карт' },
    { key: 'cardDeckCreate', permissionKey: 'cardDeck.create', label: 'Создание колод' },
    { key: 'cardTableCreate', permissionKey: 'cardTable.create', label: 'Создание столов' },
    { key: 'cardRulesetManage', permissionKey: 'cardRuleset.manage', label: 'Управление системами правил' },
    { key: 'cardRulesManage', permissionKey: 'cardRules.manage', label: 'Управление правилами игр' },
  ],
};
