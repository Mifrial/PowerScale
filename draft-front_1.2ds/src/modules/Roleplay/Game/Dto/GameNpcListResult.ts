import type { GameNpcListItem } from '@/modules/Roleplay/Game/Dto/GameNpcListItem';
import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';

export interface GameNpcListResult {
  items: GameNpcListItem[];
  nextCursor: string | null;
  facets?: { tags: GameNpcTag[] };
}
