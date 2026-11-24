import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';

export const packFilterFields: FilterField[] = [
  {
    key: 'scope',
    label: 'Область',
    type: 'select',
    options: [
      { label: 'Общие', value: 'shared' },
      { label: 'Личные', value: 'personal' },
    ],
  },
];
