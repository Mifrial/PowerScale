import type { GameBattleSheet } from '@/modules/Roleplay/Game/Dto/GameBattleSheet';
import type { GamePhpOpenStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenStrike';
import type { GamePhpOpenWideStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenWideStrike';
import type { GamePhpProcessSessionView } from '@/modules/Roleplay/Game/Dto/GamePhpProcessSessionView';
import type { ConcomitantRider } from '@/modules/Roleplay/Game/Dto/ConcomitantRider';

/** Ответ game.getBattleSheets. */
export interface GameBattleSheets {
  battleId: number;
  /** Версия боя на момент ответа: по ней клиент отбрасывает запоздавшие ответы. */
  battleVersion?: number;
  characters: { type: 'character'; id: number; name: string; actualVersion: number }[];
  npcs: { type: 'npc'; id: number; name: string; actualVersion: number }[];
  sheets: GameBattleSheet[];
  /** Открытый удар 1 → 1: им живёт окно защиты в realtime. */
  openStrike?: GamePhpOpenStrike | null;
  openWideStrike?: GamePhpOpenWideStrike | null;
  /** Открытые сессии процесса по ключам участников боя. */
  processSessions?: Record<string, GamePhpProcessSessionView>;
  /** Слоты долга ОД по ключам участников боя. */
  actionDebt?: Record<string, unknown>;
  /** Живые сопутствующие действия по ключам участников боя. */
  concomitant?: Record<string, { riders: ConcomitantRider[] }>;
  /** Текущая скорость участников по ключам боя. */
  currentSpeed?: Record<
    string,
    {
      horizontal?: { direction: string | null; stepsPerActionPoint: number };
      vertical?: { direction: string | null; stepsPerActionPoint: number };
    }
  >;
}
