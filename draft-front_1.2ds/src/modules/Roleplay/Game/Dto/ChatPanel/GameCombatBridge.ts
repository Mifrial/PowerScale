import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { CharacterModerationProjection } from '@/modules/Roleplay/Game/Dto/CharacterModerationProjection';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { ProcessNotice } from '@/modules/Roleplay/Game/Dto/ProcessNotice';

/** Общие данные боя, которые чат использует для списка говорящих и токен-источников. */
export interface GameCombatBridge {
  memberships: GameCharacterMembership[];
  npcs: GameNpc[];
  moderationByCharacterId: Record<number, CharacterModerationProjection>;
  revisionRules: Rule[];
  mechanics: Mechanic[];
  activeSpeakerKey: string | null;
  statusNotice: string | null;
  statusError: string | null;
  loadError: string | null;
  processNotice: ProcessNotice | null;
  setActiveSpeakerKey: (key: string | null) => void;
  openEntity: (entityKey: string) => Promise<void>;
  reload: () => Promise<void>;
  clearProcessNotice: () => void;
  continueProcess: () => void;
}
