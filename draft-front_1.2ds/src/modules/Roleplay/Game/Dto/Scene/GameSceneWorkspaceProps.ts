import type { GameSceneBattleRosterBridge } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneBattleRosterBridge';
import type { GameSceneMovementBridge } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneMovementBridge';

/** Входные данные рабочей области игровой сцены. */
export interface GameSceneWorkspaceProps {
  gameId: number;
  sceneId: number;
  /** Плотная компоновка для встраивания в узкий контейнер. */
  compact?: boolean;
  /** Рабочая область встроена в другую страницу без верхней панели. */
  embedded?: boolean;
  /** Фаза, состав или текущая сцена изменились: владельцу пора перечитать список. */
  onStateChanged?: () => void;
  /** Движение изменило бой: перечитать листы, ОД и шкалу. */
  onBattleChanged?: () => void;
  /** Начало исполнения маршрута: фоновые перечитывания боя можно приостановить. */
  onMovementBegin?: () => void;
  /** Конец исполнения маршрута: перечитать листы один раз. */
  onMovementEnd?: () => Promise<void> | void;
  /** Бой связан со сценой: состав меняется через бой. */
  battleRoster?: GameSceneBattleRosterBridge | null;
  /** Текущий участник боя: правила, лист, скорость и ОД для планировщика. */
  movementBridge?: GameSceneMovementBridge | null;
}
