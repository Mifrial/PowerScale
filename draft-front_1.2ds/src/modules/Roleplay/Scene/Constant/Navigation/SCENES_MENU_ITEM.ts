import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { ROLEPLAY_MENU_SECTION_ID } from '@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID';

export const SCENES_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'scenes',
  title: 'Локации',
  to: '/scenes',
  icon: 'mdi-map-legend',
  order: 56,
  sectionId: ROLEPLAY_MENU_SECTION_ID,
};
