import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Подписи фаз игровой сцены. */
export const GAME_SCENE_STATUS_LABELS: Record<GameScenePhase, string> = {
  draft: 'Черновик',
  preparing: 'Расстановка',
  active: 'Идёт',
  finished: 'Завершена',
};
