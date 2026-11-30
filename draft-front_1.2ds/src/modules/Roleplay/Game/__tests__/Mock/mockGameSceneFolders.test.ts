import { describe, expect, it } from 'vitest';
import type { GameSceneFolder } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneFolder';
import { mockGameSceneApi } from '@/modules/Roleplay/Game/Mock/mockGameSceneApi';

const gameId = 778;
const folders: GameSceneFolder[] = [
  { code: 'city', name: 'Город', description: '', parentCode: '', sortOrder: 0, icon: 'mdi-city' },
  { code: 'dungeon', name: 'Подземелье', description: '', parentCode: '', sortOrder: 1, icon: 'mdi-cave' },
];

describe('mockGameSceneApi: папки сцен', () => {
  it('хранит дерево, переносит сцену и сбрасывает исчезнувшую папку', async () => {
    await mockGameSceneApi.saveSceneFolders(gameId, folders);
    const copied = await mockGameSceneApi.copy({ gameId, locationId: 1 });

    const moved = await mockGameSceneApi.moveSceneToFolder(gameId, {
      sceneId: copied.id,
      folderCode: 'dungeon',
    });
    expect(moved).toEqual({ sceneId: copied.id, folderCode: 'dungeon' });

    const listed = await mockGameSceneApi.listScenes(gameId);
    expect(listed.scenes.find((scene) => scene.id === copied.id)?.folderCode).toBe('dungeon');

    const read = await mockGameSceneApi.getSceneFolders(gameId);
    expect(read.folders.map((folder) => folder.code)).toEqual(['city', 'dungeon']);

    await mockGameSceneApi.saveSceneFolders(gameId, [folders[0]]);
    const after = await mockGameSceneApi.listScenes(gameId);
    expect(after.scenes.find((scene) => scene.id === copied.id)?.folderCode).toBe('');
  });

  it('отвергает неизвестную папку', async () => {
    const copied = await mockGameSceneApi.copy({ gameId, locationId: 1 });

    await expect(
      mockGameSceneApi.moveSceneToFolder(gameId, { sceneId: copied.id, folderCode: 'нет' }),
    ).rejects.toThrow('Папка не найдена');
  });
});
