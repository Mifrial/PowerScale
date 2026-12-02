import { describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import type { RouteLocationNormalizedLoaded } from 'vue-router';
import { routes } from '@/modules/Roleplay/Map/routes';
import { useMapBreadcrumbsStore } from '@/modules/Roleplay/Map/Store/mapBreadcrumbs';
import { useUserStore } from '@/modules/Core/User/init';
import type { User } from '@/modules/Core/User/Dto/User';

function routeOf(params: Record<string, string>): RouteLocationNormalizedLoaded {
  return { params } as unknown as RouteLocationNormalizedLoaded;
}

function crumbsOf(routeName: string, params: Record<string, string>) {
  const record = routes.find((route) => route.name === routeName);
  const resolve = record?.meta?.crumb;
  if (!resolve) throw new Error(`No crumb resolver for ${routeName}`);

  return resolve(routeOf(params));
}

/** Готовит пинью с текущим пользователем id=1. */
function prepare(userId = 1): void {
  setActivePinia(createPinia());
  useUserStore().currentUser = { id: userId } as User;
}

describe('Map routes: крошки карты', () => {
  it('до загрузки падает на id', () => {
    prepare();

    expect(crumbsOf('MapDetail', { id: '4' })).toEqual([{ title: 'Карты', to: '/maps' }, { title: 'Карта #4' }]);
  });

  it('после загрузки показывает кликабельную папку и имя карты', () => {
    prepare();
    const store = useMapBreadcrumbsStore();
    store.id = 4;
    store.name = 'Окрестности Аустана';
    store.ownerId = 1;
    store.folderCode = 'dolina-desyati-tysyach-rek';
    store.folderName = 'Долина десяти тысяч рек';

    expect(crumbsOf('MapDetail', { id: '4' })).toEqual([
      { title: 'Карты', to: '/maps' },
      { title: 'Долина десяти тысяч рек', to: '/maps?folder=dolina-desyati-tysyach-rek' },
      { title: 'Окрестности Аустана' },
    ]);
  });

  it('ведёт в библиотеку владельца, если карта чужая', () => {
    prepare(9);
    const store = useMapBreadcrumbsStore();
    store.id = 4;
    store.name = 'Окрестности Аустана';
    store.ownerId = 2;
    store.folderCode = 'dolina-desyati-tysyach-rek';
    store.folderName = 'Долина десяти тысяч рек';

    expect(crumbsOf('MapDetail', { id: '4' })).toEqual([
      { title: 'Карты', to: '/maps' },
      { title: 'Долина десяти тысяч рек', to: '/maps/library/2?folder=dolina-desyati-tysyach-rek' },
      { title: 'Окрестности Аустана' },
    ]);
  });

  it('не берёт подписи чужой карты и карты без папки', () => {
    prepare();
    const store = useMapBreadcrumbsStore();
    store.id = 4;
    store.name = 'Окрестности Аустана';
    store.ownerId = 1;
    store.folderCode = 'dolina-desyati-tysyach-rek';
    store.folderName = 'Долина десяти тысяч рек';

    expect(crumbsOf('MapDetail', { id: '5' })).toEqual([{ title: 'Карты', to: '/maps' }, { title: 'Карта #5' }]);

    store.id = 5;
    store.name = 'Аустан';
    store.folderCode = '';
    store.folderName = '';

    expect(crumbsOf('MapDetail', { id: '5' })).toEqual([{ title: 'Карты', to: '/maps' }, { title: 'Аустан' }]);
  });
});
