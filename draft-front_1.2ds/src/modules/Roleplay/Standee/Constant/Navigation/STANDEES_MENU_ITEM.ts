import type { MenuItem } from '@/modules/Core/UI/Dto/Navigation/MenuItem';
import { ADMINISTRATION_MENU_SECTION_ID } from '@/modules/Core/User/Constant/Navigation/ADMINISTRATION_MENU_SECTION_ID';

export const STANDEES_MENU_ITEM: MenuItem = {
  kind: 'menuItem',
  id: 'standees',
  title: 'Модельки',
  to: '/admin/standees',
  icon: 'mdi-human-male',
  order: 30,
  sectionId: ADMINISTRATION_MENU_SECTION_ID,
};
