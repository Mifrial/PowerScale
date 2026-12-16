import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { CARDS_MENU_SECTION_ID } from '@/modules/Cards/Card/Constant/Navigation/CARDS_MENU_SECTION_ID';

export const CARD_TABLES_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'cardTables',
  title: 'Столы',
  to: '/cards/tables',
  icon: 'mdi-table',
  order: 10,
  sectionId: CARDS_MENU_SECTION_ID,
};
