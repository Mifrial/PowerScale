import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';

/** Готовность сцены к игре: черновик или уже готова. */
export type GameSceneStatus = 'draft' | 'ready';

/**
 * Подписи статуса сцены.
 *
 * Статус — это готовность, а не текущая фаза: `active`/`finished` уже прошли
 * черновик и остаются готовыми к игре.
 */
export const GAME_SCENE_STATUS_LABELS: Record<GameSceneStatus, string> = {
  draft: 'Черновик',
  ready: 'Готово к игре',
};

/** Статус сцены по её фазе. */
export function gameSceneStatusOf(phase: GameScenePhase): GameSceneStatus {
  return phase === 'draft' ? 'draft' : 'ready';
}
