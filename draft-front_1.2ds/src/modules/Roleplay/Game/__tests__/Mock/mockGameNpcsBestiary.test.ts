import { describe, expect, it } from 'vitest';
import { mockGameApi } from '@/modules/Roleplay/Game/Mock/mockGameApi';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';
import { EXTRAS_NPC_FOLDER } from '@/modules/Roleplay/Game/Constant/NpcFolder/EXTRAS_NPC_FOLDER';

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

  it('материализованные существа попадают в папку «Статисты»', async () => {
    const result = await mockGameApi.spawnBestiary(7, {
      creatureId: 9,
      count: 2,
      names: [],
      idempotencyKey: 'mock-extras-folder',
    });

    const items = (await mockGameApi.getNpcList({ gameId: 7 })).items.filter((npc) => result.npcIds.includes(npc.id));
    expect(items).toHaveLength(2);
    for (const npc of items) expect(npc.folderCode).toBe(EXTRAS_NPC_FOLDER.code);

    const folders = (await mockGameApi.getNpcFolders(7, true)).folders;
    const extras = folders.filter((folder) => folder.code === EXTRAS_NPC_FOLDER.code);
    expect(extras).toHaveLength(1);
    expect(extras[0]?.name).toBe(EXTRAS_NPC_FOLDER.name);
    expect(extras[0]?.count).toBeGreaterThanOrEqual(2);
  });
});
