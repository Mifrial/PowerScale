import type { RouteLocationNormalizedLoaded, RouteRecordRaw } from 'vue-router';
import type { BreadcrumbItem } from '@/router/BreadcrumbItem';
import { useCurrentUser } from '@/modules/Core/User/init';
import { useMapBreadcrumbsStore } from '@/modules/Roleplay/Map/Store/mapBreadcrumbs';

/** Куда ведёт крошка папки: своя библиотека или чужая. */
function folderLink(ownerId: number | null, folderCode: string): string {
  const query = `folder=${encodeURIComponent(folderCode)}`;
  if (ownerId === null) return `/maps?${query}`;
  const { userId } = useCurrentUser();

  return ownerId === userId.value ? `/maps?${query}` : `/maps/library/${ownerId}?${query}`;
}

/** Крошки карты: библиотека → папка → карта; подписи приходят после загрузки. */
function mapDetailCrumb(to: RouteLocationNormalizedLoaded): BreadcrumbItem[] {
  const crumbs: BreadcrumbItem[] = [{ title: 'Карты', to: '/maps' }];
  const store = useMapBreadcrumbsStore();
  const known = store.id === Number(to.params.id) && store.name !== '';
  if (known && store.folderCode !== '' && store.folderName !== '') {
    crumbs.push({ title: store.folderName, to: folderLink(store.ownerId, store.folderCode) });
  }
  crumbs.push({ title: known ? store.name : `Карта #${to.params.id ?? ''}` });

  return crumbs;
}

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
      crumb: mapDetailCrumb,
    },
  },
];
