import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { CARDS_MENU_SECTION_ID } from '@/modules/Cards/Card/Constant/Navigation/CARDS_MENU_SECTION_ID';

export const CARD_RULES_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'cardRules',
  title: 'Правила игр',
  to: '/cards/rules',
  icon: 'mdi-book-open-page-variant',
  order: 40,
  sectionId: CARDS_MENU_SECTION_ID,
};
