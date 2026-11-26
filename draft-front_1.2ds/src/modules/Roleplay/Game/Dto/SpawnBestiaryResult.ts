import type { BestiaryMigration } from '@/modules/Roleplay/Game/Dto/BestiaryMigration';

/** Итог спавна: пишется в game_command.result и возвращается при replay. */
export interface SpawnBestiaryResult {
  npcIds: number[];
  creatureId: number;
  batchId: number;
  migration?: BestiaryMigration;
}
