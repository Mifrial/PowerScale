import { describe, expect, it } from 'vitest';
import { mockGameApi } from '@/modules/Roleplay/Game/Mock/mockGameApi';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';

describe('mockGameNpcs: спавн с потерей элементов', () => {
  it('требует подтверждения и сохраняет результат по ключу', async () => {
    const base = {
      creatureId: 9,
      count: 2,
      names: [],
      idempotencyKey: 'mock-migration-1',
      variationId: 53,
    };

    const failure = mockGameApi.spawnBestiary(7, base);
    await expect(failure).rejects.toBeInstanceOf(GameApiError);
    await expect(failure).rejects.toMatchObject({ code: 'GAME_BESTIARY_MIGRATION_CONFLICT' });

    const confirmed = await mockGameApi.spawnBestiary(7, { ...base, acknowledgeLoss: true });
    expect(confirmed.migration?.applied).toBe(true);
    expect(confirmed.migration?.changes.length).toBeGreaterThan(0);
    expect(await mockGameApi.spawnBestiary(7, { ...base, acknowledgeLoss: true })).toEqual(confirmed);
  });

  it('обычный спавн без вариации не несёт отчёт миграции', async () => {
    const result = await mockGameApi.spawnBestiary(7, {
      creatureId: 9,
      count: 1,
      names: [],
      idempotencyKey: 'mock-migration-plain',
    });

    expect(result.migration).toBeUndefined();
  });
});
