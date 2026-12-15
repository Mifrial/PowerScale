import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { ROLEPLAY_MENU_SECTION_ID } from '@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID';

export const CHARACTERS_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'characters',
  title: 'Персонажи',
  to: '/characters',
  icon: 'mdi-account-group',
  order: 50,
  sectionId: ROLEPLAY_MENU_SECTION_ID,
};
