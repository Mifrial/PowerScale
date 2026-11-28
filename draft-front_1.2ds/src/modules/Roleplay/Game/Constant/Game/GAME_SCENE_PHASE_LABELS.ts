import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Подписи фаз сцены: `draft` — сцена ещё вне игры. */
export const GAME_SCENE_PHASE_LABELS: Record<GameScenePhase, string> = {
  draft: 'Вне игры',
  preparing: 'Расстановка',
  active: 'Идёт',
  finished: 'Завершена',
};
