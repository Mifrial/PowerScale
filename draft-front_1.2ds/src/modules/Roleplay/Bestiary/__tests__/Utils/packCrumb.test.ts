import { describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import type { RouteLocationNormalizedLoaded } from 'vue-router';
import { routes } from '@/modules/Roleplay/Bestiary/routes';
import { useBestiaryCrumbStore } from '@/modules/Roleplay/Bestiary/Store/crumbs';

function crumbsOf(packId: string) {
  const record = routes.find((route) => route.name === 'BestiaryPack');
  const resolve = record?.meta?.crumb;
  if (!resolve) throw new Error('No crumb resolver for BestiaryPack');

  return resolve({ params: { packId } } as unknown as RouteLocationNormalizedLoaded);
}

describe('Bestiary routes: хлебные крошки пака', () => {
  it('после загрузки показывает имя пака, а не общий заголовок', () => {
    setActivePinia(createPinia());
    useBestiaryCrumbStore().setPack(7, 'Долина десяти тысяч рек');

    expect(crumbsOf('7')).toEqual([{ title: 'Бестиарий', to: '/bestiary' }, { title: 'Долина десяти тысяч рек' }]);
  });

  it('до загрузки — фолбэк на заголовок маршрута', () => {
    setActivePinia(createPinia());

    expect(crumbsOf('7')).toEqual([{ title: 'Бестиарий', to: '/bestiary' }, { title: 'Пак существ' }]);
  });
});
