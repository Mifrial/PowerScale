import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { GameApi } from '@/modules/Roleplay/Game/Service/GameApi';
import { mockGameApi } from '@/modules/Roleplay/Game/Mock/mockGameApi';

describe('GameApi: спавн пачки существа', () => {
  const runAction = vi.fn();
  let api: GameApi;

  beforeEach(() => {
    runAction.mockReset();
    api = new GameApi({ runAction } as unknown as Engine);
  });

  it('отправляет gameId, creatureId и клиентский ключ', async () => {
    runAction.mockResolvedValue({ success: true, data: { npcIds: [1, 2], creatureId: 9, batchId: 11 } });

    const result = await api.spawnBestiary(7, {
      creatureId: 9,
      count: 2,
      names: [],
      idempotencyKey: 'uuid-1',
    });

    expect(runAction).toHaveBeenCalledWith(
      'game.spawnBestiary',
      { gameId: 7, creatureId: 9, count: 2, names: [], idempotencyKey: 'uuid-1' },
      undefined,
    );
    expect(result).toEqual({ npcIds: [1, 2], creatureId: 9, batchId: 11 });
  });

  it('отправляет acknowledgeLoss только при явном подтверждении', async () => {
    runAction.mockResolvedValue({
      success: true,
      data: { npcIds: [3], creatureId: 9, batchId: 12, migration: { applied: true } },
    });

    const result = await api.spawnBestiary(7, {
      creatureId: 9,
      count: 1,
      names: [],
      idempotencyKey: 'uuid-2',
      acknowledgeLoss: true,
    });

    expect(runAction).toHaveBeenCalledWith(
      'game.spawnBestiary',
      { gameId: 7, creatureId: 9, count: 1, names: [], idempotencyKey: 'uuid-2', acknowledgeLoss: true },
      undefined,
    );
    expect(result.migration).toEqual({ applied: true });
  });

  it('мок возвращает ту же пачку при повторе ключа', async () => {
    const data = {
      creatureId: 9,
      count: 2,
      names: [],
      idempotencyKey: 'mock-uuid-1',
    };
    const first = await mockGameApi.spawnBestiary(7, data);
    const replay = await mockGameApi.spawnBestiary(7, data);

    expect(replay).toEqual(first);
    expect(
      (await mockGameApi.getNpcList({ gameId: 7 })).items.filter((npc) => npc.batchId === first.batchId),
    ).toHaveLength(2);
  });
});
