import type { RouteLocationNormalizedLoaded, RouteRecordRaw } from 'vue-router';
import type { BreadcrumbItem } from '@/router/BreadcrumbItem';
import { useSceneStore } from '@/modules/Roleplay/Scene/Store/scenes';

function sceneCrumb(to: RouteLocationNormalizedLoaded, suffix: string | null): BreadcrumbItem[] {
  const store = useSceneStore();
  const id = String(to.params.id ?? '');
  const crumbs: BreadcrumbItem[] = [
    { title: 'Локации', to: '/scenes' },
    { title: store.currentSceneName ?? `Локация #${id}`, to: `/scenes/${id}` },
  ];
  if (suffix !== null) {
    crumbs.push({ title: suffix });
  }

  return crumbs;
}

export const routes: RouteRecordRaw[] = [
  {
    path: 'scenes',
    name: 'Scenes',
    component: () => import('@/modules/Roleplay/Scene/Page/ScenesListPage.vue'),
    meta: {
      title: 'Локации',
      crumb: () => [{ title: 'Локации', to: '/scenes' }],
    },
  },
  {
    path: 'scenes/:id/edit',
    name: 'SceneEditor',
    component: () => import('@/modules/Roleplay/Scene/Page/SceneEditorPage.vue'),
    meta: {
      title: 'Редактор локации',
      crumb: (to) => sceneCrumb(to, 'Редактор'),
    },
  },
  {
    path: 'scenes/:id',
    name: 'SceneDetail',
    component: () => import('@/modules/Roleplay/Scene/Page/SceneDetailPage.vue'),
    meta: {
      title: 'Локация',
      crumb: (to) => sceneCrumb(to, null),
    },
  },
];

if (import.meta.env.DEV) {
  // Стенд эффектов: только в dev, в боевой сборке маршрута нет вовсе.
  routes.push({
    path: 'scenes-fx-lab',
    name: 'SceneFxLab',
    component: () => import('@/modules/Roleplay/Scene/Page/SceneFxLabPage.vue'),
    meta: {
      title: 'FX-лаборатория',
      crumb: () => [{ title: 'FX-лаборатория', to: '/scenes-fx-lab' }],
    },
  });
}
