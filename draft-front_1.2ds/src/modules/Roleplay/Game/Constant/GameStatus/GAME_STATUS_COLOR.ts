import type { GameStatus } from '@/modules/Roleplay/Game/Enum/GameStatus';

export const GAME_STATUS_COLOR: Record<GameStatus, string> = {
  draft: 'on-surface-variant',
  recruiting: 'info',
  in_process: 'primary',
  paused: 'warning',
  completed: 'secondary',
};
