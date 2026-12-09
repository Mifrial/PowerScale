import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { GamePhpParticipant } from '@/modules/Roleplay/Game/Dto/GamePhpParticipant';
import type { GamePhpSpellDeviation } from '@/modules/Roleplay/Game/Dto/GamePhpSpellDeviation';
import type { GamePhpPendingSpellCast } from '@/modules/Roleplay/Game/Dto/GamePhpPendingSpellCast';
import type { GamePhpSpellChain } from '@/modules/Roleplay/Game/Dto/GamePhpSpellChain';
import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';

/** Применённое сервером улучшение каста. */
export interface GamePhpSpellCastAppliedUpgrade {
  code: string;
  name: string;
  value: number;
  actionPointDelta: number;
  checkAdvantage: number;
  resistancePenetration: number;
  requiredPowerDelta: number;
  sourceKey?: string | null;
}

/** Одна цель взрыва в ответе каста. */
export interface GamePhpSpellCastBurstRow {
  target: { type: 'character' | 'npc'; id: number };
  damage: DimensionalNumberValue | null;
  injury: DimensionalNumberValue | null;
  sheetVersion: number;
}

/** Блок насыщения в ответе каста. */
export interface GamePhpSpellCastSaturation {
  sourceCode?: string | null;
  minRating?: number;
  ratingPerStep?: number;
  powerPerStep?: number;
  rating?: number;
  maxSteps?: number;
  steps?: number;
  ratingSpent?: number;
  powerDelta?: number;
  remainingRating?: number;
}

/** Поставленный хвост снижения Сложности. */
export interface GamePhpSpellCastNextCast {
  sourceRuleCode?: string | null;
  delta?: number | null;
  maxTotalActionCost?: number | null;
  sourceCode?: string | null;
}

/** Ответ каста (game.runAction kind spell; game.castSpell — алиас). */
export interface GamePhpSpellCastResult {
  phase?: 'check' | 'resolve' | 'abort';
  castId?: string | null;
  battleId?: number;
  version?: number;
  cast: {
    difficulty: DimensionalNumberValue;
    needsCheck: boolean;
    roll: Record<string, unknown> | null;
    castOk?: boolean;
    upgrades?: GamePhpSpellCastAppliedUpgrade[];
    instrument?: { inventoryId: number; code: string; name: string } | null;
    usedPower?: DimensionalNumberValue;
    usedPowerAtStart?: DimensionalNumberValue;
  };
  /** Заём маны предметов: отдельные планы списания. */
  borrow?: { sourceKey: string; cost: number; before: number; after: number; steps: number }[] | null;
  saturation?: GamePhpSpellCastSaturation | null;
  deviation?: GamePhpSpellDeviation | null;
  burst?: GamePhpSpellCastBurstRow[] | null;
  nextCast?: GamePhpSpellCastNextCast[];
  spent: number;
  caster: GamePhpParticipant & { sheetVersion: number };
  target: (GamePhpParticipant & { sheetVersion: number }) | null;
  /** Цели площадного заклинания с версиями листов после записи. */
  targets?: (GamePhpParticipant & { sheetVersion: number })[] | null;
  /** Наложенные длительные эффекты по каждой цели. */
  activeEffects?: Record<string, unknown>[] | null;
  /** Визуальные эффекты из спеки заклинания; null — карточка ничего не рисует. */
  sceneEffect?: GameSceneEffectRequest | null;
  autoFail: boolean;
  spellSr: number | null;
  spellDamage: DimensionalNumberValue | null;
  injury: DimensionalNumberValue | null;
  consequence: Record<string, unknown>;
  /** Каст ушёл в долг ОД: эффект появится после полной оплаты. */
  debt?: boolean;
  /** Остаток долга в ОД. */
  remaining?: number;
  /** Полная цена каста в ОД. */
  total?: number;
  /** Продолжение цепи после попадания; null — цепь не открыта. */
  chain?: GamePhpSpellChain | null;
  pendingSpellCast?: GamePhpPendingSpellCast | null;
}
