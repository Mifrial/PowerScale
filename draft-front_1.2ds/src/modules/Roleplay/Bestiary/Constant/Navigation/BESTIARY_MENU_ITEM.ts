import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { ROLEPLAY_MENU_SECTION_ID } from '@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID';

export const BESTIARY_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'bestiary',
  title: 'Бестиарий',
  to: '/bestiary',
  icon: 'mdi-paw',
  order: 46,
  sectionId: ROLEPLAY_MENU_SECTION_ID,
};
