import type { ColumnDefinition } from '@/modules/Core/UI/Dto/Grid/ColumnDefinition';

export const columns: ColumnDefinition[] = [
  { key: 'code', label: 'Код', type: 'string' },
  { key: 'title', label: 'Название', type: 'string', meta: { clickable: true } },
  {
    key: 'isActive',
    label: 'Рисуется',
    type: 'boolean',
    meta: {
      trueLabel: 'Да',
      falseLabel: 'Нет',
      trueIcon: 'mdi-check-circle',
      falseIcon: 'mdi-cancel',
      trueColor: 'success',
      falseColor: 'on-surface-variant',
    },
  },
  {
    key: 'isListed',
    label: 'В выборе',
    type: 'boolean',
    meta: {
      trueLabel: 'Да',
      falseLabel: 'Нет',
      trueIcon: 'mdi-eye',
      falseIcon: 'mdi-eye-off',
      trueColor: 'primary',
      falseColor: 'on-surface-variant',
    },
  },
  {
    key: 'isBroken',
    label: 'Битый',
    type: 'boolean',
    meta: {
      trueLabel: 'Да',
      falseLabel: 'Нет',
      trueIcon: 'mdi-alert',
      falseIcon: 'mdi-check',
      trueColor: 'error',
      falseColor: 'success',
    },
  },
];
