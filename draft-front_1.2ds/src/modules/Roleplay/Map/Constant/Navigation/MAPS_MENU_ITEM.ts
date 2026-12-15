import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { ROLEPLAY_MENU_SECTION_ID } from '@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID';

export const MAPS_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'maps',
  title: 'Карты',
  to: '/maps',
  icon: 'mdi-map-outline',
  order: 55,
  sectionId: ROLEPLAY_MENU_SECTION_ID,
};
