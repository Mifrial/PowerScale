import type { RouteRecordRaw } from 'vue-router';

export const routes: RouteRecordRaw[] = [
  {
    path: 'maps',
    name: 'Maps',
    component: () => import('@/modules/Roleplay/Map/Page/MapsListPage.vue'),
    meta: {
      title: 'Моя библиотека карт',
      crumb: () => [{ title: 'Карты', to: '/maps' }],
    },
  },
  {
    path: 'maps/libraries',
    name: 'MapLibraries',
    component: () => import('@/modules/Roleplay/Map/Page/MapLibrariesPage.vue'),
    meta: {
      title: 'Библиотеки карт',
      crumb: () => [{ title: 'Карты', to: '/maps' }, { title: 'Библиотеки' }],
    },
  },
  {
    path: 'maps/library/:ownerId',
    name: 'MapLibrary',
    component: () => import('@/modules/Roleplay/Map/Page/MapLibraryPage.vue'),
    meta: {
      title: 'Библиотека карт',
      crumb: (to) => [
        { title: 'Карты', to: '/maps' },
        { title: 'Библиотеки', to: '/maps/libraries' },
        { title: `Библиотека #${to.params.ownerId ?? ''}` },
      ],
    },
  },
  {
    path: 'maps/:id',
    name: 'MapDetail',
    component: () => import('@/modules/Roleplay/Map/Page/MapDetailPage.vue'),
    // Доступ проверяется внутри страницы: чужая приватная карта отвечает MAP_DENIED.
    meta: {
      title: 'Карта',
      crumb: (to) => [{ title: 'Карты', to: '/maps' }, { title: `Карта #${to.params.id ?? ''}` }],
    },
  },
];
