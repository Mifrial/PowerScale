import type { RouteRecordRaw } from 'vue-router';

export const adminChildren: RouteRecordRaw[] = [
  {
    path: 'standees',
    meta: { crumb: () => [{ title: 'Модельки', to: '/admin/standees' }], requiresAny: ['standee.view'] },
    children: [
      {
        path: '',
        name: 'Standees',
        component: () => import('@/modules/Roleplay/Standee/Page/StandeesListPage.vue'),
      },
      {
        path: 'new',
        name: 'StandeeNew',
        component: () => import('@/modules/Roleplay/Standee/Page/StandeeNewPage.vue'),
        meta: {
          title: 'Новый набор моделек',
          crumb: () => [{ title: 'Новый набор' }],
          requiresAny: ['standee.create'],
        },
      },
      {
        path: ':id/edit',
        name: 'StandeeEdit',
        component: () => import('@/modules/Roleplay/Standee/Page/StandeeEditPage.vue'),
        meta: {
          title: 'Редактор набора моделек',
          crumb: () => [{ title: 'Редактор' }],
          requiresAny: ['standee.edit'],
        },
      },
    ],
  },
];
