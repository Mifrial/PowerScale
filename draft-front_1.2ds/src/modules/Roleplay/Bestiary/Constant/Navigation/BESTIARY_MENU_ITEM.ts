import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';

export const BESTIARY_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'bestiary',
  title: 'Бестиарий',
  to: '/bestiary',
  icon: 'mdi-paw',
  order: 46,
};
