import { createMemoryHistory, createRouter } from 'vue-router';
import type { PageRouteRecord } from '@/modules/Core/UI/Dto/Theme/PageRouteRecord';
import { standaloneRoutes } from '@/modules/Core/Auth/routes';
import { cardsSessionRoutes } from '@/modules/Cards/routes';
import { sessionRoutes } from '@/modules/Roleplay/Game/routes';
import { moduleChildren } from '@/router/moduleRoutes';

/**
 * Маршруты приложения в той же memory-оболочке, что и router/index.ts:
 * standalone, полноэкранные сессии и дочерние маршруты оболочки.
 * Живёт рядом с router, потому что групповые агрегаторы доступны только точкам
 * сборки, а `no-foreign-module-internals` запрещает импорт их внутренностей:
 * §8 плана шага 7 указывает путь внутри Core/UI, но оттуда фикстуру не собрать.
 */
export function getPageRouteRecords(): PageRouteRecord[] {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      ...standaloneRoutes,
      ...sessionRoutes,
      ...cardsSessionRoutes,
      { path: '/', component: { render: () => null }, children: moduleChildren },
    ],
  });

  return router.getRoutes();
}
