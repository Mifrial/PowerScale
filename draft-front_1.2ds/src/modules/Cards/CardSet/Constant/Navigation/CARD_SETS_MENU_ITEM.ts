import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { CARDS_MENU_SECTION_ID } from '@/modules/Cards/Card/Constant/Navigation/CARDS_MENU_SECTION_ID';

export const CARD_SETS_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'cardSets',
  title: 'Наборы карт',
  to: '/cards/sets',
  icon: 'mdi-card-multiple',
  order: 30,
  sectionId: CARDS_MENU_SECTION_ID,
};
