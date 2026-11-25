import type { FilterField } from '@/modules/Core/UI/Dto/Filter/Field';

/** Поиск по описанию раздела — отдельное поле в попапе фильтр-бара. */
export const packContentFilterFields: FilterField[] = [
  { key: 'description', label: 'Описание раздела', type: 'string' },
];
