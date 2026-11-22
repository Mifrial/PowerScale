import type { RouteLocationNormalizedLoaded, RouteRecordRaw } from 'vue-router';
import type { BreadcrumbItem } from '@/router/BreadcrumbItem';
import { useBestiaryCrumbStore } from '@/modules/Roleplay/Bestiary/Store/crumbs';

function packCrumb(to: RouteLocationNormalizedLoaded): BreadcrumbItem[] {
  const packId = String(to.params.packId ?? '');
  const title = useBestiaryCrumbStore().getPackTitle(packId) ?? 'Пак существ';

  return [{ title: 'Бестиарий', to: '/bestiary' }, { title }];
}

/** Маршруты бестиария: список паков и страница пака. */
export const routes: RouteRecordRaw[] = [
  {
    path: 'bestiary',
    name: 'BestiaryPacks',
    component: () => import('@/modules/Roleplay/Bestiary/Page/BestiaryPacksPage.vue'),
    meta: {
      title: 'Бестиарий',
      crumb: () => [{ title: 'Бестиарий', to: '/bestiary' }],
    },
  },
  {
    path: 'bestiary/:packId',
    name: 'BestiaryPack',
    props: true,
    component: () => import('@/modules/Roleplay/Bestiary/Page/BestiaryPackPage.vue'),
    meta: {
      title: 'Пак существ',
      crumb: (to) => packCrumb(to),
    },
  },
];
