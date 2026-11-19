import { describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import type { RouteLocationNormalizedLoaded } from 'vue-router';
import { routes } from '@/modules/Roleplay/Game/routes';
import { useGameStore } from '@/modules/Roleplay/Game/Store/games';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';

const npc = { id: 5, name: 'Гаррик' } as GameNpc;

function routeOf(id: string, npcId: string): RouteLocationNormalizedLoaded {
  return { params: { id, npcId } } as unknown as RouteLocationNormalizedLoaded;
}

function crumbsOf(routeName: string, id: string, npcId: string) {
  const record = routes.find((route) => route.name === routeName);
  const resolve = record?.meta?.crumb;
  if (!resolve) throw new Error(`No crumb resolver for ${routeName}`);

  return resolve(routeOf(id, npcId));
}

function loadedStore(): ReturnType<typeof useGameStore> {
  setActivePinia(createPinia());
  const store = useGameStore();
  store.currentGame = { game: { name: 'Битва арбузов' } } as GameDetail;
  store.setCurrentNpc(npc);

  return store;
}

describe('Game routes: хлебные крошки НПС', () => {
  it('деталка: Игры / Игра / НПС', () => {
    loadedStore();

    expect(crumbsOf('NpcDetail', '1', '5')).toEqual([
      { title: 'Игры', to: '/games' },
      { title: 'Битва арбузов', to: '/games/1' },
      { title: 'Гаррик', to: '/games/1/npcs/5' },
    ]);
  });

  it('редактирование: Игры / Игра / НПС / Редактирование', () => {
    loadedStore();

    expect(crumbsOf('NpcEdit', '1', '5')).toEqual([
      { title: 'Игры', to: '/games' },
      { title: 'Битва арбузов', to: '/games/1' },
      { title: 'Гаррик', to: '/games/1/npcs/5' },
      { title: 'Редактирование' },
    ]);
  });

  it('до загрузки — фолбэк на идентификаторы из маршрута', () => {
    setActivePinia(createPinia());

    expect(crumbsOf('NpcEdit', '1', '5')).toEqual([
      { title: 'Игры', to: '/games' },
      { title: '1', to: '/games/1' },
      { title: '5', to: '/games/1/npcs/5' },
      { title: 'Редактирование' },
    ]);
  });

  it('clearCurrent сбрасывает имя НПС, чтобы не залипло прошлое', () => {
    const store = loadedStore();
    store.clearCurrent();

    expect(store.currentNpc).toBeNull();
  });
});
