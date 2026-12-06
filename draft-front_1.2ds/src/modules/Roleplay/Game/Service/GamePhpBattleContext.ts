import type { GameInitiative } from '@/modules/Roleplay/Game/Dto/GameInitiative';
import type { GameInitiativeOrderEntry } from '@/modules/Roleplay/Game/Dto/GameInitiativeOrderEntry';
import type { GamePhpOpenStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenStrike';
import type { GamePhpBattleMark } from '@/modules/Roleplay/Game/Dto/GamePhpBattleMark';
import type { GamePhpOpenWideStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenWideStrike';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { GamePhpPendingSpellCast } from '@/modules/Roleplay/Game/Dto/GamePhpPendingSpellCast';
import type { GamePhpSpellChain } from '@/modules/Roleplay/Game/Dto/GamePhpSpellChain';
import type { ConcomitantRider } from '@/modules/Roleplay/Game/Dto/ConcomitantRider';
import { ref, type Ref } from 'vue';

/** Числовой бой PHP для команд P4. */
export class GamePhpBattleContext {
  private readonly battleVersionRef = ref(1);
  private readonly sceneIdRef = ref<number | null>(null);

  battleId: number | null = null;
  sheetVersionByKey: Record<string, number> = {};
  lastDebt = false;
  lastOrder: GameInitiativeOrderEntry[] | null = null;
  lastScale: GameInitiative | null = null;
  openStrike: GamePhpOpenStrike | null = null;
  openWideStrike: GamePhpOpenWideStrike | null = null;
  pendingActionEffects: Record<string, PendingActionEffect[]> = {};
  /** Живые сопутствующие действия по ключам участников боя. */
  concomitantByKey: Record<string, ConcomitantRider[]> = {};
  pendingSpellCast: Ref<GamePhpPendingSpellCast | null> = ref(null);
  /** Незавершённая цепь после каста или доплаты долга. */
  pendingChain: Ref<{ chain: GamePhpSpellChain; castId: string; version: number } | null> = ref(null);
  battleMarks: GamePhpBattleMark[] = [];

  /**
   * Версия боя для команд.
   *
   * Реактивная: мост движения — `computed`, и без зависимости от версии он
   * остаётся с устаревшим числом после серии шагов и закрытия процесса.
   */
  get battleVersion(): number {
    return this.battleVersionRef.value;
  }

  set battleVersion(version: number) {
    this.battleVersionRef.value = version;
  }

  /**
   * Сцена привязанного боя.
   *
   * Реактивная, как `battleVersion`: дистанция удара — computed, и без
   * зависимости от сцены она осталась бы «ручной» после `game.get`.
   */
  get sceneId(): number | null {
    return this.sceneIdRef.value;
  }

  set sceneId(sceneId: number | null) {
    this.sceneIdRef.value = sceneId;
  }

  /** Запомнить бой. Сцена не затирается, если аргумент не передан. */
  rememberBattle(battleId: number, version: number, sceneId?: number | null): void {
    if (this.battleId === battleId && version < this.battleVersion) return;
    this.battleId = battleId;
    this.battleVersion = version;
    if (sceneId !== undefined) this.sceneId = sceneId;
  }

  rememberOrder(order: GameInitiativeOrderEntry[]): void {
    this.lastOrder = order;
  }

  rememberScale(scale: GameInitiative): void {
    this.lastScale = scale;
  }

  /**
   * Открытый удар и версия боя, к которой он относится.
   *
   * Ответ, снятый до более свежей версии, не должен воскрешать уже закрытое
   * окно защиты: такой удар отбрасываем.
   */
  rememberOpenStrike(strike: GamePhpOpenStrike | null, version?: number): void {
    if (version !== undefined && this.battleId !== null && version < this.battleVersion) return;
    this.openStrike = strike;
  }

  rememberOpenWideStrike(strike: GamePhpOpenWideStrike | null, version?: number): void {
    if (version !== undefined && this.battleId !== null && version < this.battleVersion) return;
    this.openWideStrike = strike;
  }

  rememberPending(pending: Record<string, PendingActionEffect[]>): void {
    this.pendingActionEffects = pending;
  }

  /** Полная карта попутчиков из проекции боя. */
  rememberConcomitant(ByKey: Record<string, { riders: ConcomitantRider[] }>): void {
    const next: Record<string, ConcomitantRider[]> = {};
    for (const [key, value] of Object.entries(ByKey)) {
      if (Array.isArray(value?.riders)) next[key] = value.riders;
    }
    this.concomitantByKey = next;
  }

  /** Попутчики одного актора после объявления или кредита. */
  rememberRiders(key: string, riders: ConcomitantRider[]): void {
    this.concomitantByKey = { ...this.concomitantByKey, [key]: riders };
  }

  ridersOf(key: string | null): ConcomitantRider[] {
    return key ? (this.concomitantByKey[key] ?? []) : [];
  }

  rememberPendingSpellCast(pending: GamePhpPendingSpellCast | null): void {
    this.pendingSpellCast.value = pending;
  }

  rememberPendingChain(value: { chain: GamePhpSpellChain; castId: string; version: number } | null): void {
    this.pendingChain.value = value;
  }

  rememberBattleMarks(marks: GamePhpBattleMark[]): void {
    this.battleMarks = marks;
  }

  getScale(): GameInitiative | null {
    return this.lastScale;
  }

  takeOrder(): GameInitiativeOrderEntry[] | null {
    const order = this.lastOrder;
    this.lastOrder = null;

    return order;
  }

  rememberSheet(entityKey: string, actualVersion: number): void {
    this.sheetVersionByKey[entityKey] = actualVersion;
  }

  rememberDebt(debt: boolean, version?: number): void {
    this.lastDebt = debt;
    if (typeof version === 'number') this.battleVersion = version;
  }

  clear(): void {
    this.battleId = null;
    this.battleVersion = 1;
    this.sceneId = null;
    this.sheetVersionByKey = {};
    this.lastDebt = false;
    this.lastOrder = null;
    this.lastScale = null;
    this.openStrike = null;
    this.openWideStrike = null;
    this.pendingActionEffects = {};
    this.concomitantByKey = {};
    this.pendingSpellCast.value = null;
    this.pendingChain.value = null;
    this.battleMarks = [];
  }
}
