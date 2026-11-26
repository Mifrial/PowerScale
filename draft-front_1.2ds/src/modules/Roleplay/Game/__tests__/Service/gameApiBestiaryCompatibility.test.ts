import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { GameApi } from '@/modules/Roleplay/Game/Service/GameApi';
import { mockGameApi } from '@/modules/Roleplay/Game/Mock/mockGameApi';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';

describe('GameApi: отчёт совместимости пака', () => {
  const runAction = vi.fn();
  let api: GameApi;

  beforeEach(() => {
    runAction.mockReset();
    api = new GameApi({ runAction } as unknown as Engine);
  });

  it('отправляет gameId, variationId и отбор существ', async () => {
    runAction.mockResolvedValue({ success: true, data: { matchPercent: 100, items: [] } });

    const report = await api.checkBestiaryPackCompatibility(7, 50, [21, 22]);

    expect(runAction).toHaveBeenCalledWith(
      'game.checkBestiaryPackCompatibility',
      { gameId: 7, variationId: 50, creatureIds: [21, 22] },
      undefined,
    );
    expect(report.matchPercent).toBe(100);
  });

  it('пробрасывает code и details ошибки', async () => {
    runAction.mockResolvedValue({
      success: false,
      error: { code: 'GAME_NOT_FOUND', message: 'Нет вариации', details: { variationId: 50 } },
    });

    await expect(api.checkBestiaryPackCompatibility(7, 50)).rejects.toMatchObject({
      code: 'GAME_NOT_FOUND',
      details: { variationId: 50 },
    });
    await expect(api.checkBestiaryPackCompatibility(7, 50)).rejects.toBeInstanceOf(GameApiError);
  });

  it('мок даёт разные сценарии по номеру вариации', async () => {
    const same = await mockGameApi.checkBestiaryPackCompatibility(7, 51);
    const partial = await mockGameApi.checkBestiaryPackCompatibility(7, 52);
    const conflict = await mockGameApi.checkBestiaryPackCompatibility(7, 53);

    expect(same.matchPercent).toBe(100);
    expect(partial.changed).toBe(1);
    expect(conflict.conflicted).toBeGreaterThan(0);
    expect((await mockGameApi.checkBestiaryPackCompatibility(7, 52, [21])).total).toBe(1);
  });
});
