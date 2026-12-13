import type { PermissionCategory } from '@/modules/Core/User/Interface/PermissionCategory';

export const STANDEE_PERMISSION_CATEGORY: PermissionCategory = {
  key: 'standee',
  label: 'Модельки',
  actions: [
    { key: 'view', label: 'Просмотр' },
    { key: 'create', label: 'Создание' },
    { key: 'edit', label: 'Редактирование' },
    { key: 'disable', label: 'Отключение' },
  ],
};
