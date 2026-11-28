import type { SceneToolDefinition } from '@/modules/Roleplay/Scene/Dto/SceneToolDefinition';

/** Цвет зоны расстановки по умолчанию. */
export const GAME_DEPLOY_ZONE_COLOR = '#22c55e';

/** Режим расстановки: карту не рисуем, только выбираем и двигаем фигуры. */
export const GAME_SCENE_SETUP_TOOLS: SceneToolDefinition[] = [
  {
    id: 'select',
    label: 'Выбор',
    icon: 'mdi-cursor-default',
    kind: null,
    shapeType: null,
    props: {},
    group: 'select',
    variant: 'Объект',
  },
];

/**
 * Инструменты игровой сцены.
 *
 * Зона живёт только в Game-политике `deploy_zone`. Постановка фигур сюда не
 * входит: это действие панели участников, а не геометрический инструмент.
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
];
