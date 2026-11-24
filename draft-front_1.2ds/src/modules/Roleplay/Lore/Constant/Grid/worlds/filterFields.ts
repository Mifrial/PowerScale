import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';

/** Поля фильтра списка миров кодекса; текстовый поиск встроен в FilterBar. */
export const worldFilterFields: FilterField[] = [
  {
    key: 'state',
    label: 'Состояние',
    type: 'select',
    options: [
      { label: 'Активные', value: 'active' },
      { label: 'Архив', value: 'archived' },
      { label: 'Все', value: 'all' },
    ],
  },
];
