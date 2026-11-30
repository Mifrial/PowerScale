import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import type { RouteRecordRaw } from 'vue-router';
import { sessionRoutes } from '@/modules/Roleplay/Game/routes';

const shellRoute: RouteRecordRaw = {
  path: '/',
  component: { template: '<div />' },
  children: [
    {
      path: 'games/:id/:tab?',
      name: 'GameDetail',
      component: { template: '<div />' },
    },
  ],
};

describe('маршрут игровой сессии', () => {
  it('открывает полноэкранную сессию, а не вкладку карточки игры', () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [...sessionRoutes, shellRoute],
    });

    expect(router.resolve('/games/5/play').name).toBe('GameSession');
    expect(router.resolve('/games/5/play').params.id).toBe('5');
    expect(router.resolve('/games/5/chat').name).toBe('GameDetail');
  });
});
