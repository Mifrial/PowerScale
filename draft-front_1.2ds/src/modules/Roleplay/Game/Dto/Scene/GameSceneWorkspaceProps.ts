/** Входные данные рабочей области игровой сцены. */
export interface GameSceneWorkspaceProps {
  gameId: number;
  sceneId: number;
  /** Плотная компоновка для встраивания в узкий контейнер. */
  compact?: boolean;
  /** Рабочая область встроена в другую страницу без верхней панели. */
  embedded?: boolean;
}
