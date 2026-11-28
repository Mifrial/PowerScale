import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';

/** Фильтр списка сцен игры: фаза; текстовый поиск встроен в FilterBar. */
export const GAME_SCENE_FILTER_FIELDS: FilterField[] = [
  {
    key: 'status',
    label: 'Фаза',
    type: 'select',
    options: [
      { label: 'Черновик', value: 'draft' },
      { label: 'Расстановка', value: 'preparing' },
      { label: 'Идёт', value: 'active' },
      { label: 'Завершена', value: 'finished' },
    ],
  },
];
