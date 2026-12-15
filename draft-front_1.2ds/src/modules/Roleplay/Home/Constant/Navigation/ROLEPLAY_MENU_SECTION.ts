import type { MenuSection } from '@/modules/Core/UI/Dto/Navigation/MenuSection';
import { ROLEPLAY_MENU_SECTION_ID } from '@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION_ID';

export const ROLEPLAY_MENU_SECTION: MenuSection = {
  kind: 'menuSection',
  id: ROLEPLAY_MENU_SECTION_ID,
  title: 'Ролевые игры',
  icon: 'mdi-dice-multiple',
  order: 40,
};
