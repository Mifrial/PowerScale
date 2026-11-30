import type { User } from '@/modules/Core/User/Dto/User';
import type { CharacterModerationProjection } from '@/modules/Roleplay/Game/Dto/CharacterModerationProjection';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';

/** Данные для построения списка источников речи игрового чата. */
export interface SpeakerOptionsInput {
  user: User | null;
  memberships: GameCharacterMembership[];
  moderationByCharacterId: Record<number, CharacterModerationProjection>;
  npcs: GameNpc[];
  canEdit: boolean;
}
