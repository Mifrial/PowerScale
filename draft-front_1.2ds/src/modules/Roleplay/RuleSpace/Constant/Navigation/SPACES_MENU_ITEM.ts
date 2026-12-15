import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { ROLEPLAY_MENU_SECTION_ID } from '@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID';

export const SPACES_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'spaces',
  title: 'Пространства',
  to: '/spaces',
  icon: 'mdi-cube-outline',
  order: 40,
  sectionId: ROLEPLAY_MENU_SECTION_ID,
};
