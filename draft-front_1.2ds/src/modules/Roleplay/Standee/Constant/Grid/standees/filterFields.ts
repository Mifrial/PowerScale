import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';

export const filterFields: FilterField[] = [
  { key: 'code', label: 'Код', type: 'string' },
  { key: 'title', label: 'Название', type: 'string' },
  {
    key: 'isActive',
    label: 'Рисуется',
    type: 'select',
    options: [
      { label: 'Да', value: true },
      { label: 'Нет', value: false },
    ],
  },
  {
    key: 'isListed',
    label: 'В выборе',
    type: 'select',
    options: [
      { label: 'Да', value: true },
      { label: 'Нет', value: false },
    ],
  },
];
