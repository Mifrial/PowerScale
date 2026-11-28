import type { SceneToolDefinition } from '@/modules/Roleplay/Scene/Dto/SceneToolDefinition';

/** Цвет зоны расстановки по умолчанию. */
export const GAME_DEPLOY_ZONE_COLOR = '#22c55e';

/**
 * Инструменты игровой сцены.
 *
 * Зона живёт только в Game-политике `deploy_zone`; `piece-npc` не создаёт
 * геометрию, а передаёт клик документу сцены.
 */
export const GAME_SCENE_TOOLS: SceneToolDefinition[] = [
  {
    id: 'deploy-zone',
    label: 'Зона',
    icon: 'mdi-selection',
    kind: 'deploy_zone',
    shapeType: 'rect',
    props: { label: 'Зона расстановки', color: GAME_DEPLOY_ZONE_COLOR },
    group: 'deploy-zone',
    variant: 'Прямоугольник',
  },
  {
    id: 'deploy-zone-polygon',
    label: 'Зона',
    icon: 'mdi-vector-polygon',
    kind: 'deploy_zone',
    shapeType: 'polygon',
    props: { label: 'Зона расстановки', color: GAME_DEPLOY_ZONE_COLOR },
    group: 'deploy-zone',
    variant: 'Полигон',
  },
  {
    id: 'piece-npc',
    label: 'НПС',
    icon: 'mdi-account',
    kind: null,
    shapeType: null,
    props: {},
    target: 'piece',
    hidden: true,
  },
];
