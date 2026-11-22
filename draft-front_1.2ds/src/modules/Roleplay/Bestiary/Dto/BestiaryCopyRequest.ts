import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';

/** Вход bestiary.copyTo: игра задаёт метки сама, остальные области — явно. */
export interface BestiaryCopyRequest {
  creatureId: number;
  targetScope: BestiaryScope;
  gameId?: number;
  targetSpaceId?: number;
  targetRevision?: number;
  /** Исправленные после конфликта choices. */
  choices?: Record<string, unknown>;
}
