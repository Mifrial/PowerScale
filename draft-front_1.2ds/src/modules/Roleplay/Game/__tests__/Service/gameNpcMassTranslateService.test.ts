import { describe, expect, it, vi } from 'vitest';
import type { IGameApi } from '@/modules/Roleplay/Game/Interface/IGameApi';
import type { NpcMassTranslateBatch } from '@/modules/Roleplay/Game/Dto/NpcMassTranslateBatch';
import { GameNpcMassTranslateService } from '@/modules/Roleplay/Game/Service/GameNpcMassTranslateService';
import { NPC_MASS_TRANSLATE_BATCH_SIZE } from '@/modules/Roleplay/Game/Constant/Npc/NPC_MASS_TRANSLATE_BATCH_SIZE';

function batch(overrides: Partial<NpcMassTranslateBatch>): NpcMassTranslateBatch {
  return {
    processed: 0,
    translated: 0,
    unchanged: 0,
    changed: 0,
    total: 7,
    nextCursorNpcId: 0,
    done: false,
    skipped: [],
    ...overrides,
  };
}

describe('GameNpcMassTranslateService', () => {
  it('гонит батчи до done, аккумулирует счётчики и фиксирует первый total', async () => {
    const pages = [
      batch({ processed: 2, translated: 2, nextCursorNpcId: 12, total: 7 }),
      batch({ processed: 2, unchanged: 2, nextCursorNpcId: 25, total: 9 }),
      batch({ processed: 1, changed: 1, nextCursorNpcId: 30, total: 9, done: true }),
    ];
    const translateNpcs = vi
      .fn()
      .mockResolvedValueOnce(pages[0])
      .mockResolvedValueOnce(pages[1])
      .mockResolvedValueOnce(pages[2]);
    const api = { translateNpcs } as unknown as IGameApi;
    const progress = vi.fn();

    const result = await new GameNpcMassTranslateService().runAll(5, progress, undefined, api);

    expect(translateNpcs.mock.calls.map((call) => [call[1], call[2]])).toEqual([
      [0, NPC_MASS_TRANSLATE_BATCH_SIZE],
      [12, NPC_MASS_TRANSLATE_BATCH_SIZE],
      [25, NPC_MASS_TRANSLATE_BATCH_SIZE],
    ]);
    expect(progress).toHaveBeenCalledTimes(3);
    expect(result).toEqual({
      processed: 5,
      translated: 2,
      unchanged: 2,
      changed: 1,
      total: 7,
      nextCursorNpcId: 30,
      done: true,
      skipped: [],
    });
  });

  it('собирает пропущенных НПС со всех батчей', async () => {
    const firstSkip = { npcId: 2, name: 'Вторец', reason: 'content_changed', details: ['sheet: -5 → 1'] };
    const secondSkip = { npcId: 9, name: 'Другой', reason: 'foreign_space', details: [] };
    const pages = [
      batch({ nextCursorNpcId: 5, skipped: [firstSkip] }),
      batch({ nextCursorNpcId: 10, done: true, skipped: [secondSkip] }),
    ];
    const translateNpcs = vi.fn().mockResolvedValueOnce(pages[0]).mockResolvedValueOnce(pages[1]);
    const api = { translateNpcs } as unknown as IGameApi;

    const result = await new GameNpcMassTranslateService().runAll(5, vi.fn(), undefined, api);

    expect(result.skipped).toEqual([firstSkip, secondSkip]);
  });

  it('пробрасывает AbortSignal и не глотает ошибку', async () => {
    const controller = new AbortController();
    const translateNpcs = vi.fn().mockImplementation(async () => {
      controller.abort();
      throw new Error('aborted');
    });
    const api = { translateNpcs } as unknown as IGameApi;

    await expect(new GameNpcMassTranslateService().runAll(1, vi.fn(), controller.signal, api)).rejects.toThrow(
      'aborted',
    );
    expect(translateNpcs.mock.calls[0]?.[3]).toBe(controller.signal);
  });

  it('останавливается при зациклившемся курсоре', async () => {
    const translateNpcs = vi.fn().mockResolvedValue(batch({ processed: 1, translated: 1, nextCursorNpcId: 0 }));
    const api = { translateNpcs } as unknown as IGameApi;

    await expect(new GameNpcMassTranslateService().runAll(1, vi.fn(), undefined, api)).rejects.toThrow(
      'cursor did not advance',
    );
  });
});
