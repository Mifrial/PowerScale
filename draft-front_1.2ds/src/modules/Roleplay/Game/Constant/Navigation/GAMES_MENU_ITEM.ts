import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { ROLEPLAY_MENU_SECTION_ID } from '@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID';

export const GAMES_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'games',
  title: 'Игры',
  to: '/games',
  icon: 'mdi-gamepad-variant',
  order: 60,
  sectionId: ROLEPLAY_MENU_SECTION_ID,
};
