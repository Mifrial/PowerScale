import { describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import type { RouteLocationNormalizedLoaded } from 'vue-router';
import { routes } from '@/modules/Roleplay/Map/routes';
import { useMapBreadcrumbsStore } from '@/modules/Roleplay/Map/Store/mapBreadcrumbs';

function routeOf(params: Record<string, string>): RouteLocationNormalizedLoaded {
  return { params } as unknown as RouteLocationNormalizedLoaded;
}

function crumbsOf(routeName: string, params: Record<string, string>) {
  const record = routes.find((route) => route.name === routeName);
  const resolve = record?.meta?.crumb;
  if (!resolve) throw new Error(`No crumb resolver for ${routeName}`);

  return resolve(routeOf(params));
}

describe('Map routes: крошки карты', () => {
  it('до загрузки падает на id', () => {
    setActivePinia(createPinia());

    expect(crumbsOf('MapDetail', { id: '4' })).toEqual([{ title: 'Карты', to: '/maps' }, { title: 'Карта #4' }]);
  });

  it('после загрузки показывает папку и имя карты', () => {
    setActivePinia(createPinia());
    const store = useMapBreadcrumbsStore();
    store.id = 4;
    store.name = 'Окрестности Аустана';
    store.folderName = 'Долина десяти тысяч рек';

    expect(crumbsOf('MapDetail', { id: '4' })).toEqual([
      { title: 'Карты', to: '/maps' },
      { title: 'Долина десяти тысяч рек' },
      { title: 'Окрестности Аустана' },
    ]);
  });

  it('не берёт подписи чужой карты и карты без папки', () => {
    setActivePinia(createPinia());
    const store = useMapBreadcrumbsStore();
    store.id = 4;
    store.name = 'Окрестности Аустана';
    store.folderName = 'Долина десяти тысяч рек';

    expect(crumbsOf('MapDetail', { id: '5' })).toEqual([{ title: 'Карты', to: '/maps' }, { title: 'Карта #5' }]);

    store.id = 5;
    store.name = 'Аустан';
    store.folderName = '';

    expect(crumbsOf('MapDetail', { id: '5' })).toEqual([{ title: 'Карты', to: '/maps' }, { title: 'Аустан' }]);
  });
});
