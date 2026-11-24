import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';

/** Поля фильтра списка карт; текстовый поиск встроен в FilterBar. */
export const mapFilterFields: FilterField[] = [
  {
    key: 'isArchived',
    label: 'Архив',
    type: 'select',
    options: [
      { label: 'Активные', value: false },
      { label: 'В архиве', value: true },
    ],
  },
];
