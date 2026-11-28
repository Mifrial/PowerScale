import { describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import type { RouteLocationNormalizedLoaded } from 'vue-router';
import { routes } from '@/modules/Roleplay/Game/routes';
import { useGameStore } from '@/modules/Roleplay/Game/Store/games';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';

function routeOf(params: Record<string, string>): RouteLocationNormalizedLoaded {
  return { params } as unknown as RouteLocationNormalizedLoaded;
}

function crumbsOf(routeName: string, params: Record<string, string>) {
  const record = routes.find((route) => route.name === routeName);
  const resolve = record?.meta?.crumb;
  if (!resolve) throw new Error(`No crumb resolver for ${routeName}`);

  return resolve(routeOf(params));
}

function loadedStore(): void {
  setActivePinia(createPinia());
  const store = useGameStore();
  store.currentGame = { game: { name: 'Битва арбузов' } } as GameDetail;
}

describe('Game routes: вкладки и крошки сцен', () => {
  it('вкладка получает подпись в крошках', () => {
    loadedStore();

    expect(crumbsOf('GameDetail', { id: '1', tab: 'scenes' })).toEqual([
      { title: 'Игры', to: '/games' },
      { title: 'Битва арбузов', to: '/games/1' },
      { title: 'Сцены' },
    ]);
  });

  it('страница сцены до загрузки падает на id', () => {
    loadedStore();

    expect(crumbsOf('GameSceneDetail', { id: '1', sceneId: '7' })).toEqual([
      { title: 'Игры', to: '/games' },
      { title: 'Битва арбузов', to: '/games/1' },
      { title: 'Сцены', to: '/games/1/scenes' },
      { title: 'Сцена #7', to: '/games/1/scenes/7' },
    ]);
  });

  it('редактор сцены добавляет подпись', () => {
    loadedStore();

    expect(crumbsOf('GameSceneEditor', { id: '1', sceneId: '7' })).toEqual([
      { title: 'Игры', to: '/games' },
      { title: 'Битва арбузов', to: '/games/1' },
      { title: 'Сцены', to: '/games/1/scenes' },
      { title: 'Сцена #7', to: '/games/1/scenes/7' },
      { title: 'Редактор' },
    ]);
  });

  it('после загрузки берёт имя сцены из стора', () => {
    loadedStore();
    const scenes = useGameScenesStore();
    scenes.geometry = { id: 7, name: 'Мельница' } as GameSceneGeometry;

    expect(crumbsOf('GameSceneDetail', { id: '1', sceneId: '7' })).toEqual([
      { title: 'Игры', to: '/games' },
      { title: 'Битва арбузов', to: '/games/1' },
      { title: 'Сцены', to: '/games/1/scenes' },
      { title: 'Мельница', to: '/games/1/scenes/7' },
    ]);
  });
});
