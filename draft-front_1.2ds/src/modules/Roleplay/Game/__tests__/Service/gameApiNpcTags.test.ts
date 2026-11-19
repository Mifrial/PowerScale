import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { GameApi } from '@/modules/Roleplay/Game/Service/GameApi';

describe('GameApi: теги НПС с цветом', () => {
  const runAction = vi.fn();
  let api: GameApi;

  beforeEach(() => {
    runAction.mockReset();
    api = new GameApi({ runAction } as unknown as Engine);
  });

  it('getNpcList разбирает объекты тегов и facets, отбрасывая мусор', async () => {
    runAction.mockResolvedValue({
      success: true,
      data: {
        items: [
          {
            id: 1,
            name: 'НПС',
            actualVersion: 1,
            tags: [{ code: 'торговец', label: 'Торговец', color: '#42B883' }, 'старый-формат', null, 5],
          },
        ],
        nextCursor: null,
        facets: { tags: [{ code: 'торговец', label: 'Торговец', color: '#aabbcc' }, 7] },
      },
    });

    const result = await api.getNpcList({ gameId: 1, withFacets: true });

    expect(result.items[0]?.tags).toEqual([{ code: 'торговец', label: 'Торговец', color: '#42B883' }]);
    expect(result.facets?.tags).toEqual([{ code: 'торговец', label: 'Торговец', color: '#aabbcc' }]);
  });

  it('getNpc разбирает объекты тегов', async () => {
    runAction.mockResolvedValue({
      success: true,
      data: {
        npcId: 2,
        gameId: 1,
        name: 'НПС',
        version: { choices: {}, sheet: {} },
        actualVersion: 1,
        tags: [{ code: 'маг', label: 'Маг', color: '#112233' }],
      },
    });

    const npc = await api.getNpc(1, 2);

    expect(npc.tags).toEqual([{ code: 'маг', label: 'Маг', color: '#112233' }]);
  });

  it('setNpcTagColors отправляет один action с gameId и цветами', async () => {
    runAction.mockResolvedValue({ success: true, data: [] });

    await api.setNpcTagColors(3, [{ code: 'маг', color: '#AABBCC' }]);

    expect(runAction).toHaveBeenCalledTimes(1);
    expect(runAction.mock.calls[0]?.[0]).toBe('game.setNpcTagColors');
    expect(runAction.mock.calls[0]?.[1]).toEqual({ gameId: 3, colors: [{ code: 'маг', color: '#AABBCC' }] });
  });
});
