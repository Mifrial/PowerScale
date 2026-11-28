import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { GameApi } from '@/modules/Roleplay/Game/Service/GameApi';

describe('GameApi папки NPC', () => {
  const runAction = vi.fn();
  let api: GameApi;

  beforeEach(() => {
    runAction.mockReset();
    api = new GameApi({ runAction } as unknown as Engine);
  });

  it('читает дерево со счётчиками', async () => {
    runAction.mockResolvedValue({
      success: true,
      data: {
        folders: [
          {
            code: 'town',
            name: 'Город',
            description: '',
            parentCode: '',
            sortOrder: 0,
            icon: '',
            count: 3,
          },
        ],
      },
    });

    const result = await api.getNpcFolders(7, true);

    expect(runAction.mock.calls[0]?.[0]).toBe('game.getNpcFolders');
    expect(runAction.mock.calls[0]?.[1]).toEqual({ gameId: 7, withCounts: true });
    expect(result.folders[0]).toMatchObject({ code: 'town', parentCode: '', count: 3 });
  });

  it('передаёт поиск и теги в счётчики папок', async () => {
    runAction.mockResolvedValue({ success: true, data: { folders: [] } });

    await api.getNpcFolders(7, true, { query: 'Шаша', tags: ['вор'] });

    expect(runAction.mock.calls[0]?.[1]).toEqual({
      gameId: 7,
      withCounts: true,
      query: 'Шаша',
      tags: ['вор'],
    });
  });

  it('сохраняет дерево полным списком', async () => {
    runAction.mockResolvedValue({ success: true, data: [] });
    const folders = [{ code: 'town', name: 'Город', description: '', parentCode: '', sortOrder: 0, icon: '' }];

    await api.saveNpcFolders(7, folders);

    expect(runAction.mock.calls[0]).toEqual(['game.saveNpcFolders', { gameId: 7, folders }, undefined]);
  });

  it('переносит NPC с CAS', async () => {
    runAction.mockResolvedValue({
      success: true,
      data: { npcId: 4, folderCode: 'town', actualVersion: 3 },
    });

    const result = await api.moveNpcToFolder(7, {
      npcId: 4,
      folderCode: 'town',
      expectedNpcActualVersion: 2,
    });

    expect(runAction.mock.calls[0]?.[0]).toBe('game.moveNpcToFolder');
    expect(runAction.mock.calls[0]?.[1]).toEqual({
      gameId: 7,
      npcId: 4,
      folderCode: 'town',
      expectedNpcActualVersion: 2,
    });
    expect(result).toEqual({ npcId: 4, folderCode: 'town', actualVersion: 3 });
  });

  it('шлёт folderCodes и читает folderCode строки списка', async () => {
    runAction.mockResolvedValue({
      success: true,
      data: {
        items: [
          {
            id: 4,
            name: 'Торговец',
            actualVersion: 1,
            tags: [],
            folderCode: 'town',
          },
        ],
        nextCursor: null,
      },
    });

    const result = await api.getNpcList({ gameId: 7, folderCodes: ['town'] });

    expect(runAction.mock.calls[0]?.[1]).toEqual({ gameId: 7, folderCodes: ['town'] });
    expect(result.items[0]?.folderCode).toBe('town');
  });

  it('добавляет folderCode в создание NPC', async () => {
    runAction.mockResolvedValue({
      success: true,
      data: {
        npcId: 9,
        gameId: 7,
        name: 'Новый',
        version: null,
        actualVersion: 1,
        tags: [],
        visibility: { scope: 'all', userIds: [], sections: [] },
        folderCode: 'town',
      },
    });

    await api.createNpc(7, {
      name: 'Новый',
      shortDescription: null,
      fullDescription: null,
      tags: [],
      visibility: [],
      folderCode: 'town',
    });

    expect(runAction.mock.calls[0]?.[1]).toMatchObject({ gameId: 7, folderCode: 'town' });
  });
});
