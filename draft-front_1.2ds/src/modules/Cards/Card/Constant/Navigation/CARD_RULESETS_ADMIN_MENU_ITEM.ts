import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { ADMINISTRATION_MENU_SECTION_ID } from '@/modules/Core/User/Constant/Navigation/ADMINISTRATION_MENU_SECTION_ID';

export const CARD_RULESETS_ADMIN_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'cardRulesets',
  title: 'Системы правил карт',
  to: '/admin/card-rulesets',
  icon: 'mdi-book-cog-outline',
  order: 60,
  sectionId: ADMINISTRATION_MENU_SECTION_ID,
};
