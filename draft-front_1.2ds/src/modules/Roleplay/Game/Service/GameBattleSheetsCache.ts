import type { GameBattleSheets } from '@/modules/Roleplay/Game/Dto/GameBattleSheets';
import { GAME_BATTLE_SHEETS_CACHE_TTL_MS } from '@/modules/Roleplay/Game/Constant/Game/GAME_BATTLE_SHEETS_CACHE_TTL_MS';

/**
 * Кэш и схлопывание запросов `game.getBattleSheets`.
 *
 * Один каст порождает несколько независимых чтений листов (settled, overlay,
 * processes, coalescer, SSE). Здесь они делят один запрос и один ответ; TTL в
 * минуту — страховка на случай пропущенной инвалидации, явные вызовы
 * `invalidate` сбрасывают кэш сразу.
 */
export class GameBattleSheetsCache {
  private readonly entries = new Map<string, { result: GameBattleSheets; storedAt: number; battleVersion: number }>();

  private readonly inFlight = new Map<string, Promise<GameBattleSheets>>();

  private readonly epochs = new Map<string, number>();

  constructor(
    private readonly now: () => number = () => Date.now(),
    private readonly ttlMs: number = GAME_BATTLE_SHEETS_CACHE_TTL_MS,
  ) {}

  /**
   * Читает листы: свежий кэш или один общий запрос для всех ожидающих.
   *
   * `minBattleVersion` — версия боя из контекста: если кэш старше неё, данные
   * считаются устаревшими без ожидания TTL.
   */
  read(
    gameId: number,
    battleId: number,
    minBattleVersion: number,
    load: () => Promise<GameBattleSheets>,
  ): Promise<GameBattleSheets> {
    const key = this.keyOf(gameId, battleId);
    const cached = this.entries.get(key);
    if (cached !== undefined && cached.battleVersion >= minBattleVersion && this.now() - cached.storedAt < this.ttlMs) {
      return Promise.resolve(cached.result);
    }

    const current = this.inFlight.get(key);
    if (current !== undefined) return current;

    const epoch = this.epochOf(key);
    const promise = load()
      .then((result) => {
        if (this.epochOf(key) === epoch) {
          this.entries.set(key, {
            result,
            storedAt: this.now(),
            battleVersion:
              typeof result.battleVersion === 'number' && result.battleVersion > 0
                ? result.battleVersion
                : minBattleVersion,
          });
        }

        return result;
      })
      .finally(() => {
        if (this.inFlight.get(key) === promise) this.inFlight.delete(key);
      });
    this.inFlight.set(key, promise);

    return promise;
  }

  /** Сбрасывает кэш боя, всех боёв игры или целиком. */
  invalidate(gameId?: number, battleId?: number): void {
    const keys = new Set<string>([...this.entries.keys(), ...this.inFlight.keys(), ...this.epochs.keys()]);
    if (gameId !== undefined && battleId !== undefined) keys.add(this.keyOf(gameId, battleId));

    for (const key of keys) {
      if (!this.matches(key, gameId, battleId)) continue;

      this.entries.delete(key);
      this.inFlight.delete(key);
      this.epochs.set(key, this.epochOf(key) + 1);
    }
  }

  private matches(key: string, gameId?: number, battleId?: number): boolean {
    if (gameId === undefined && battleId === undefined) return true;
    if (gameId !== undefined && battleId !== undefined) return key === this.keyOf(gameId, battleId);
    if (gameId !== undefined) return key.startsWith(`${gameId}:`);

    return key.endsWith(`:${battleId}`);
  }

  private keyOf(gameId: number, battleId: number): string {
    return `${gameId}:${battleId}`;
  }

  private epochOf(key: string): number {
    return this.epochs.get(key) ?? 0;
  }
}
