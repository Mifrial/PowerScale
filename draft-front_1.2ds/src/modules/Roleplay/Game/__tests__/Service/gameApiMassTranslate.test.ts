import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { GameApi } from '@/modules/Roleplay/Game/Service/GameApi';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';

describe('GameApi.translateNpcs', () => {
  const runAction = vi.fn();
  let api: GameApi;

  beforeEach(() => {
    runAction.mockReset();
    api = new GameApi({ runAction } as unknown as Engine);
  });

  it('отправляет курсор и лимит и разбирает ответ', async () => {
    runAction.mockResolvedValue({
      success: true,
      data: {
        processed: 3,
        translated: 1,
        unchanged: 1,
        changed: 1,
        total: 9,
        nextCursorNpcId: 42,
        done: false,
        skipped: [
          {
            npcId: 2,
            name: 'Вторец',
            reason: 'content_changed',
            details: ['sheet.resources[0].bonuses[0].delta: -5 → 1'],
          },
        ],
      },
    });

    const result = await api.translateNpcs(7, 12, 3);

    expect(runAction.mock.calls[0]?.[0]).toBe('game.translateNpcs');
    expect(runAction.mock.calls[0]?.[1]).toEqual({ gameId: 7, cursorNpcId: 12, limit: 3 });
    expect(result).toEqual({
      processed: 3,
      translated: 1,
      unchanged: 1,
      changed: 1,
      total: 9,
      nextCursorNpcId: 42,
      done: false,
      skipped: [
        {
          npcId: 2,
          name: 'Вторец',
          reason: 'content_changed',
          details: ['sheet.resources[0].bonuses[0].delta: -5 → 1'],
        },
      ],
    });
  });

  it('запрашивает предпросмотр перевода НПС и разбирает отличия', async () => {
    runAction.mockResolvedValue({
      success: true,
      data: {
        kind: 'ok',
        problems: [{ message: 'Проблема' }],
        changes: ['sheet.characteristics[2].delta: -9 → 0'],
        before: { choices: {}, sheet: { characteristics: [] } },
        after: { choices: {}, sheet: { characteristics: [{ characteristicCode: 'dexterity' }] } },
      },
    });

    const result = await api.getNpcTranslationPreview(2);

    expect(runAction.mock.calls[0]?.[0]).toBe('game.previewNpcTranslation');
    expect(runAction.mock.calls[0]?.[1]).toEqual({ npcId: 2 });
    expect(result).toEqual({
      kind: 'ok',
      problems: [{ message: 'Проблема' }],
      changes: ['sheet.characteristics[2].delta: -9 → 0'],
      before: { choices: {}, sheet: { characteristics: [] } },
      after: { choices: {}, sheet: { characteristics: [{ characteristicCode: 'dexterity' }] } },
    });
  });

  it('пробрасывает ошибку action и AbortSignal', async () => {
    const controller = new AbortController();
    runAction.mockResolvedValue({
      success: false,
      error: { code: 'GAME_INVALID', message: 'session is open' },
    });

    await expect(api.translateNpcs(7, 0, 1, controller.signal)).rejects.toBeInstanceOf(GameApiError);
    expect(runAction.mock.calls[0]?.[2]).toBe(controller.signal);
  });
});
