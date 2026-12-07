import { describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { GameMapApi } from '@/modules/Roleplay/Game/Service/GameMapApi';

interface CapturedAction {
  action: string;
  payload: unknown;
}

function apiWith(data: unknown): { api: GameMapApi; calls: CapturedAction[] } {
  const calls: CapturedAction[] = [];
  const engine = {
    runAction: vi.fn(async (action: string, payload: unknown) => {
      calls.push({ action, payload });

      return { data, error: null };
    }),
  } as unknown as Engine;

  return { api: new GameMapApi(engine), calls };
}

describe('GameMapApi', () => {
  it('читает список и снимок через game.worldMap*', async () => {
    const { api, calls } = apiWith({ maps: [], canManage: false });

    await api.list(3);
    await api.get(3, 7);

    expect(calls[0]).toEqual({ action: 'game.worldMapList', payload: { gameId: 3 } });
    expect(calls[1]).toEqual({ action: 'game.worldMapGet', payload: { gameId: 3, worldMapId: 7 } });
  });

  it('передаёт вариант только когда он задан', async () => {
    const { api, calls } = apiWith({ row: {}, map: {} });

    await api.get(3, 7, 11);

    expect(calls[0].payload).toEqual({ gameId: 3, worldMapId: 7, variantId: 11 });
  });

  it('не шлёт незаданные поля в update', async () => {
    const { api, calls } = apiWith({ maps: [], canManage: true });

    await api.update(3, 7, { isCurrent: true });
    await api.update(3, 7, { visibility: 'gm' });

    expect(calls[0].payload).toEqual({ gameId: 3, worldMapId: 7, isCurrent: true });
    expect(calls[1].payload).toEqual({ gameId: 3, worldMapId: 7, visibility: 'gm' });
  });

  it('переводит отказ конверта в GameApiError', async () => {
    const engine = {
      runAction: vi.fn(async () => ({
        data: null,
        error: { code: 'GAME_INVALID', message: 'bad map' },
      })),
    } as unknown as Engine;
    const api = new GameMapApi(engine);

    await expect(api.add(3, 99)).rejects.toMatchObject({ name: 'GameApiError', code: 'GAME_INVALID' });
  });

  it('читает и сохраняет папки набора, переносит строку', async () => {
    const folder = {
      code: 'north',
      name: 'Север',
      description: '',
      parentCode: '',
      sortOrder: 0,
      icon: '',
    };
    const { api, calls } = apiWith({ folders: [folder] });

    await api.getFolders(3);
    await api.saveFolders(3, [folder]);
    await api.moveToFolder(3, 7, 'north');

    expect(calls[0]).toEqual({ action: 'game.getMapFolders', payload: { gameId: 3 } });
    expect(calls[1]).toEqual({ action: 'game.saveMapFolders', payload: { gameId: 3, folders: [folder] } });
    expect(calls[2]).toEqual({
      action: 'game.moveMapToFolder',
      payload: { gameId: 3, worldMapId: 7, folderCode: 'north' },
    });
  });
});
