import { registerMenuItem, registerMenuSection } from '@/modules/Core/UI/init';
import { HOME_MENU_ITEM } from '@/modules/Roleplay/Home/Constant/Navigation/HOME_MENU_ITEM';
import { ROLEPLAY_MENU_SECTION } from '@/modules/Roleplay/Home/Constant/Navigation/ROLEPLAY_MENU_SECTION';

export function registerHomeModule(): void {
  registerMenuItem(HOME_MENU_ITEM);
  registerMenuSection(ROLEPLAY_MENU_SECTION);
}
