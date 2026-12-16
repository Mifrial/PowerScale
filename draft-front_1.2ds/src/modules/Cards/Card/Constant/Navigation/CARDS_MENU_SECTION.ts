import type { MenuSection } from '@/modules/Core/UI/Dto/Navigation/MenuSection';
import { CARDS_MENU_SECTION_ID } from '@/modules/Cards/Card/Constant/Navigation/CARDS_MENU_SECTION_ID';

export const CARDS_MENU_SECTION: MenuSection = {
  kind: 'menuSection',
  id: CARDS_MENU_SECTION_ID,
  title: 'Карточные столы',
  icon: 'mdi-cards',
  order: 50,
};
