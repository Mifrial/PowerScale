import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { ROLEPLAY_MENU_SECTION_ID } from '@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID';

export const LORE_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'lore',
  title: 'Кодекс',
  to: '/lore',
  icon: 'mdi-book-open-page-variant',
  order: 45,
  sectionId: ROLEPLAY_MENU_SECTION_ID,
};
