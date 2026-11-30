import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { GameSceneApi } from '@/modules/Roleplay/Game/Service/GameSceneApi';

describe('GameSceneApi папки сцен', () => {
  const runAction = vi.fn();
  let api: GameSceneApi;

  beforeEach(() => {
    runAction.mockReset();
    api = new GameSceneApi({ runAction } as unknown as Engine);
  });

  it('читает дерево папок сцен', async () => {
    runAction.mockResolvedValue({
      data: {
        folders: [
          { code: 'city', name: 'Город', description: '', parentCode: '', sortOrder: 0, icon: 'mdi-city' },
        ],
      },
    });

    const result = await api.getSceneFolders(7);

    expect(runAction.mock.calls[0]).toEqual(['game.getSceneFolders', { gameId: 7 }, undefined]);
    expect(result.folders[0]).toMatchObject({ code: 'city', parentCode: '' });
  });

  it('сохраняет дерево полным списком', async () => {
    runAction.mockResolvedValue({ data: [] });
    const folders = [{ code: 'city', name: 'Город', description: '', parentCode: '', sortOrder: 0, icon: '' }];

    await api.saveSceneFolders(7, folders);

    expect(runAction.mock.calls[0]).toEqual(['game.saveSceneFolders', { gameId: 7, folders }, undefined]);
  });

  it('переносит сцену в папку', async () => {
    runAction.mockResolvedValue({ data: { sceneId: 4, folderCode: 'city' } });

    const result = await api.moveSceneToFolder(7, { sceneId: 4, folderCode: 'city' });

    expect(runAction.mock.calls[0]?.[0]).toBe('game.moveSceneToFolder');
    expect(runAction.mock.calls[0]?.[1]).toEqual({ gameId: 7, sceneId: 4, folderCode: 'city' });
    expect(result).toEqual({ sceneId: 4, folderCode: 'city' });
  });
});
