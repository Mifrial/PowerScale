import type { GameJoinPolicy } from '@/modules/Roleplay/Game/Enum/GameJoinPolicy';
import type { GameStatus } from '@/modules/Roleplay/Game/Enum/GameStatus';
import type { GameVisibility } from '@/modules/Roleplay/Game/Enum/GameVisibility';

/** Данные создания игры в наследнике выбранного пространства правил. */
export interface CreateGameWithSpaceData {
  name: string;
  shortDescription: string | null;
  description: string | null;
  inheritFromSpaceId: number;
  inheritRevision: number;
  status: GameStatus;
  visibility: GameVisibility;
  joinPolicy: GameJoinPolicy;
  osPointsLimit: number | null;
  olPointsLimit: number | null;
  orPointsLimit: number | null;
  moneyLimit: number | null;
}
