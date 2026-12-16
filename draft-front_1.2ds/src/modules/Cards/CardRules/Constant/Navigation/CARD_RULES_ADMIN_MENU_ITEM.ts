import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { ADMINISTRATION_MENU_SECTION_ID } from '@/modules/Core/User/Constant/Navigation/ADMINISTRATION_MENU_SECTION_ID';

export const CARD_RULES_ADMIN_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'cardRulesAdmin',
  title: 'Редактор правил игр',
  to: '/admin/card-guide',
  icon: 'mdi-book-edit-outline',
  order: 65,
  sectionId: ADMINISTRATION_MENU_SECTION_ID,
};
