import type { GameJoinPolicy } from '@/modules/Roleplay/Game/Enum/GameJoinPolicy';
import type { GameStatus } from '@/modules/Roleplay/Game/Enum/GameStatus';
import type { GameVisibility } from '@/modules/Roleplay/Game/Enum/GameVisibility';

/** Редактируемое состояние формы игры до сборки CreateGameData. */
export interface GameFormDraft {
  name: string;
  shortDescription: string;
  description: string;
  spaceId: number | null;
  spaceCode: string | null;
  rulesRevision: number | null;
  status: GameStatus;
  visibility: GameVisibility;
  joinPolicy: GameJoinPolicy;
  osPointsLimit: number | null;
  orPointsLimit: number | null;
  moneyLimit: number | null;
  tags: string[];
  forbiddenTags: string[];
}
