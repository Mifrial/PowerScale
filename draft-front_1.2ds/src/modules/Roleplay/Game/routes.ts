import type { RouteLocationNormalizedLoaded, RouteRecordRaw } from 'vue-router';
import type { BreadcrumbItem } from '@/router/BreadcrumbItem';
import { useGameStore } from '@/modules/Roleplay/Game/Store/games';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';

function rootCrumb(): BreadcrumbItem[] {
  return [{ title: 'Игры', to: '/games' }];
}

function gameCrumb(to: RouteLocationNormalizedLoaded, suffix: string | null): BreadcrumbItem[] {
  const store = useGameStore();
  const name = store.currentGame?.game?.name || String(to.params.id ?? 'Игра');
  const crumbs: BreadcrumbItem[] = [
    { title: 'Игры', to: '/games' },
    { title: name, to: `/games/${to.params.id}` },
  ];
  if (suffix) crumbs.push({ title: suffix });

  return crumbs;
}

/** Подписи вкладок карточки игры в хлебных крошках. */
const GAME_TAB_CRUMBS: Record<string, string> = {
  'game-chat': 'Чат игры',
  members: 'Участники',
  characters: 'Персонажи',
  moderate: 'Модерация',
  npcs: 'НПС',
  loot: 'Добыча',
  chronicle: 'Летопись',
  discussion: 'Обсуждение',
  scenes: 'Сцены',
  maps: 'Карты',
};

function gameTabCrumb(to: RouteLocationNormalizedLoaded): BreadcrumbItem[] {
  const tab = typeof to.params.tab === 'string' ? to.params.tab : null;

  return gameCrumb(to, tab === null ? null : (GAME_TAB_CRUMBS[tab] ?? null));
}

function gameSceneCrumb(to: RouteLocationNormalizedLoaded, suffix: string | null): BreadcrumbItem[] {
  const store = useGameScenesStore();
  const sceneId = Number(to.params.sceneId);
  const name = store.geometry?.id === sceneId ? store.geometry.name : `Сцена #${to.params.sceneId}`;
  const crumbs: BreadcrumbItem[] = [
    ...gameCrumb(to, null),
    { title: 'Сцены', to: `/games/${to.params.id}/scenes` },
    { title: name, to: `/games/${to.params.id}/scenes/${to.params.sceneId}` },
  ];
  if (suffix) crumbs.push({ title: suffix });

  return crumbs;
}

function npcCrumb(to: RouteLocationNormalizedLoaded, suffix: string | null): BreadcrumbItem[] {
  const store = useGameStore();
  const name = store.currentNpc?.name || String(to.params.npcId ?? 'НПС');
  const crumbs: BreadcrumbItem[] = [
    ...gameCrumb(to, null),
    { title: name, to: `/games/${to.params.id}/npcs/${to.params.npcId}` },
  ];
  if (suffix) crumbs.push({ title: suffix });

  return crumbs;
}

/** Полноэкранная игровая сессия живёт вне AppShell: без топбара, меню и мессенджера. */
export const sessionRoutes: RouteRecordRaw[] = [
  {
    path: '/games/:id/play',
    name: 'GameSession',
    component: () => import('@/modules/Roleplay/Game/Page/GameSessionPage.vue'),
    meta: { title: 'Игровая сессия' },
  },
];

export const routes: RouteRecordRaw[] = [
  {
    path: 'games',
    name: 'Games',
    component: () => import('@/modules/Roleplay/Game/Page/GamesPage.vue'),
    meta: { title: 'Игры', guestAllowed: true, crumb: rootCrumb },
  },
  {
    path: 'games/new',
    name: 'GameNew',
    component: () => import('@/modules/Roleplay/Game/Page/GameNewPage.vue'),
    meta: {
      title: 'Новая игра',
      requiresAll: ['game.create'],
      crumb: () => [...rootCrumb(), { title: 'Новая игра' }],
    },
  },
  {
    path: 'games/:id/:tab?',
    name: 'GameDetail',
    component: () => import('@/modules/Roleplay/Game/Page/GameDetailPage.vue'),
    // Без route-perm: доступ проверяется внутри страницы после загрузки (статус/видимость/участие).
    meta: { title: 'Карточка игры', crumb: gameTabCrumb },
  },
  {
    path: 'games/:id/edit',
    name: 'GameEdit',
    component: () => import('@/modules/Roleplay/Game/Page/GameEditPage.vue'),
    // Без route-perm: право редактирования (владелец/ведущие/per-game) проверяется внутри страницы.
    meta: { title: 'Настройки игры', crumb: (to) => gameCrumb(to, 'Настройки') },
  },
  {
    path: 'games/:id/scenes/:sceneId',
    name: 'GameSceneDetail',
    component: () => import('@/modules/Roleplay/Game/Page/GameSceneDetailPage.vue'),
    // Без route-perm: видимость игры и права сцены проверяются при загрузке.
    meta: { title: 'Сцена', crumb: (to) => gameSceneCrumb(to, null) },
  },
  {
    // Старая ссылка на battlemap: сцены теперь живут отдельным списком.
    path: 'games/:id/battlemap',
    redirect: (to) => ({ name: 'GameDetail', params: { id: to.params.id, tab: 'scenes' } }),
  },
  {
    path: 'games/:id/scenes/:sceneId/edit',
    name: 'GameSceneEditor',
    component: () => import('@/modules/Roleplay/Game/Page/GameSceneEditorPage.vue'),
    // Без route-perm: право редактирования сцены проверяется внутри страницы.
    meta: { title: 'Редактор сцены', crumb: (to) => gameSceneCrumb(to, 'Редактор') },
  },
  {
    path: 'games/:id/npcs/:npcId',
    name: 'NpcDetail',
    component: () => import('@/modules/Roleplay/Game/Page/NpcDetailPage.vue'),
    // Без route-perm: игра и зоны листа проверяются внутри страницы после загрузки.
    meta: { title: 'Карточка НПС', crumb: (to) => npcCrumb(to, null) },
  },
  {
    path: 'games/:id/npcs/:npcId/edit',
    name: 'NpcEdit',
    component: () => import('@/modules/Roleplay/Game/Page/NpcEditPage.vue'),
    // Без route-perm: право редактирования НПС (canEditGame) проверяется внутри страницы.
    meta: { title: 'Редактирование НПС', crumb: (to) => npcCrumb(to, 'Редактирование') },
  },
  {
    path: 'games/:id/characters/new',
    name: 'GameCharacterNew',
    component: () => import('@/modules/Roleplay/Game/Page/GameCharacterNewPage.vue'),
    // Без route-perm: участие в игре проверяется внутри страницы (создание «через игру»).
    meta: { title: 'Новый персонаж игры', crumb: (to) => gameCrumb(to, 'Новый персонаж') },
  },
];
