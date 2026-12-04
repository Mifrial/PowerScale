import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePhpParticipant } from '@/modules/Roleplay/Game/Dto/GamePhpParticipant';
import type { GameMovementResolution } from '@/modules/Roleplay/Game/Dto/GameMovementResolution';
import type { GameMovementBatchResolution } from '@/modules/Roleplay/Game/Dto/GameMovementBatchResolution';
import type { GamePhpStrikeRow } from '@/modules/Roleplay/Game/Dto/GamePhpStrikeRow';
import type { GamePhpStrikeAwaiting } from '@/modules/Roleplay/Game/Dto/GamePhpStrikeAwaiting';
import type { GamePhpManeuver } from '@/modules/Roleplay/Game/Dto/GamePhpManeuver';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { GamePhpPendingSpellCast } from '@/modules/Roleplay/Game/Dto/GamePhpPendingSpellCast';
import type { ConcomitantRider } from '@/modules/Roleplay/Game/Dto/ConcomitantRider';

/** Нормализованный ответ game.runAction. */
export interface GamePhpRunActionResult {
  kind: 'action' | 'strike' | 'wound' | 'spell';
  phase: 'declare' | 'check' | 'resolve' | 'abort' | 'respond';
  battleId: number;
  version: number;
  strikeId?: number;
  debt?: boolean;
  /** Остаток долга удара, если объявление ушло в долг. */
  remaining?: number;
  /** Полная цена действия, если объявление ушло в долг. */
  total?: number;
  closed?: boolean;
  strikes?: GamePhpStrikeRow[];
  pendingStrikes?: { index: number; target: GamePhpParticipant }[];
  awaiting?: GamePhpStrikeAwaiting[];
  maneuver?: GamePhpManeuver | null;
  spent?: number;
  sheetVersion?: number | null;
  targetKey?: string | null;
  reaction?: string | null;
  pendingActionEffects?: Record<CombatEntityKey, PendingActionEffect[]>;
  strikeManeuver?: {
    ruleCode: string;
    boosted: boolean;
    targetKey: string;
    effects: { kind: 'state'; state: string; amount: number }[];
    sheetVersion: number;
  } | null;
  operation?: string;
  target?: GamePhpParticipant;
  stateId?: number;
  battleVersion?: number;
  castId?: string;
  pendingSpellCast?: GamePhpPendingSpellCast | null;
  spellCastPhase?: 'check';
  spellCast?: Record<string, unknown>;
  spellSr?: number | null;
  spellDamage?: unknown;
  spellInjury?: unknown;
  spellTargetVersion?: number;
  /** Версия листа кастера после отклонения в касании. */
  casterSheetVersion?: { type: 'character' | 'npc'; id: number; sheetVersion: number } | null;
  /** Результат шага движения или поворота. */
  movement?: GameMovementResolution | null;
  /** Итог пачки шагов движения. */
  movementBatch?: GameMovementBatchResolution | null;
  /** Живые сопутствующие действия актора после объявления или кредита. */
  concomitant?: { declared: string | null; riders: ConcomitantRider[] } | null;
}
