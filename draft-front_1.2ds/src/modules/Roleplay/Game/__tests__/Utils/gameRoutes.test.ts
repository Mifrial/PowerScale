import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { routes } from '@/modules/Roleplay/Game/routes';

const router = createRouter({
  history: createMemoryHistory(),
  routes: [{ path: '/', component: { render: () => null }, children: routes }],
});

describe('Game routes: вкладки и сцены', () => {
  it('вкладка игры живёт в пути', () => {
    expect(router.resolve('/games/5')).toMatchObject({
      name: 'GameDetail',
      params: { id: '5' },
    });
    expect(router.resolve('/games/5/members')).toMatchObject({
      name: 'GameDetail',
      params: { id: '5', tab: 'members' },
    });
    expect(router.resolve('/games/5/scenes')).toMatchObject({
      name: 'GameDetail',
      params: { id: '5', tab: 'scenes' },
    });
  });

  it('статические маршруты выигрывают у вкладки', () => {
    expect(router.resolve('/games/5/edit').name).toBe('GameEdit');
    expect(router.resolve('/games/5/npcs/3').name).toBe('NpcDetail');
  });

  it('сцена и её редактор — отдельные пути', () => {
    expect(router.resolve('/games/5/scenes/7')).toMatchObject({
      name: 'GameSceneDetail',
      params: { id: '5', sceneId: '7' },
    });
    expect(router.resolve('/games/5/scenes/7/edit')).toMatchObject({
      name: 'GameSceneEditor',
      params: { id: '5', sceneId: '7' },
    });
  });
});
