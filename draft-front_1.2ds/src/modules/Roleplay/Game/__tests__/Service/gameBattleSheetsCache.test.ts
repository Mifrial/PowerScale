import { describe, expect, it, vi } from 'vitest';
import type { GameBattleSheets } from '@/modules/Roleplay/Game/Dto/GameBattleSheets';
import { GameBattleSheetsCache } from '@/modules/Roleplay/Game/Service/GameBattleSheetsCache';

function sheetsOf(battleVersion: number): GameBattleSheets {
  return { battleId: 2, battleVersion, characters: [], npcs: [], sheets: [] };
}

describe('GameBattleSheetsCache', () => {
  it('схлопывает одновременные чтения в один запрос', async () => {
    const cache = new GameBattleSheetsCache(() => 0, 60_000);
    const first = sheetsOf(1);
    const load = vi.fn(async () => first);

    const [left, right] = await Promise.all([cache.read(1, 2, 1, load), cache.read(1, 2, 1, load)]);

    expect(load).toHaveBeenCalledTimes(1);
    expect(left).toBe(first);
    expect(right).toBe(first);
  });

  it('отдаёт кэш до TTL и перечитывает после', async () => {
    let now = 0;
    const cache = new GameBattleSheetsCache(() => now, 60_000);
    const load = vi.fn(async () => sheetsOf(1));

    await cache.read(1, 2, 1, load);
    now = 59_999;
    await cache.read(1, 2, 1, load);
    expect(load).toHaveBeenCalledTimes(1);

    now = 60_000;
    await cache.read(1, 2, 1, load);
    expect(load).toHaveBeenCalledTimes(2);
  });

  it('перечитывает, если версия боя в контексте новее кэша', async () => {
    const cache = new GameBattleSheetsCache(() => 0, 60_000);
    const first = sheetsOf(1);
    const second = sheetsOf(2);
    const load = vi.fn().mockResolvedValueOnce(first).mockResolvedValueOnce(second);

    await cache.read(1, 2, 1, load);
    const result = await cache.read(1, 2, 2, load);

    expect(load).toHaveBeenCalledTimes(2);
    expect(result).toBe(second);
  });

  it('явная инвалидация сбрасывает кэш и незавершённый запрос', async () => {
    const cache = new GameBattleSheetsCache(() => 0, 60_000);
    let resolveFirst: (value: GameBattleSheets) => void = () => undefined;
    const first = new Promise<GameBattleSheets>((resolve) => {
      resolveFirst = resolve;
    });
    const firstLoad = vi.fn(() => first);
    const pending = cache.read(1, 2, 1, firstLoad);

    cache.invalidate(1, 2);

    const secondResult = sheetsOf(2);
    const secondLoad = vi.fn(async () => secondResult);
    const afterInvalidate = await cache.read(1, 2, 1, secondLoad);
    expect(secondLoad).toHaveBeenCalledTimes(1);
    expect(afterInvalidate).toBe(secondResult);

    resolveFirst(sheetsOf(1));
    await pending;

    // Поздний ответ старого запроса не должен затереть новый кэш.
    expect(await cache.read(1, 2, 1, secondLoad)).toBe(secondResult);
    expect(secondLoad).toHaveBeenCalledTimes(1);
  });
});
