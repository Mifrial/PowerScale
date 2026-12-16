import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { CARDS_MENU_SECTION_ID } from '@/modules/Cards/Card/Constant/Navigation/CARDS_MENU_SECTION_ID';

export const CARD_DECKS_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'cardDecks',
  title: 'Колоды',
  to: '/cards/decks',
  icon: 'mdi-cards-outline',
  order: 20,
  sectionId: CARDS_MENU_SECTION_ID,
};
