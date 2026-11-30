import { describe, expect, it, vi } from 'vitest';
import type { Router } from 'vue-router';
import type { IGameSceneApi } from '@/modules/Roleplay/Game/Interface/IGameSceneApi';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import { registerGameSceneApi } from '@/modules/Roleplay/Game/init';
import { GameSceneEditorDocument } from '@/modules/Roleplay/Game/Service/GameSceneEditorDocument';

function geometry(version: number): GameSceneGeometry {
  return {
    id: 20,
    gameId: 5,
    sourceLocationId: 1,
    sourceVersion: 2,
    name: 'Мельница',
    folderCode: '',
    description: '',
    resolution: 64,
    schemaVersion: 1,
    lighting: 'day',
    weather: 'none',
    allowBlockedPlacement: false,
    status: 'draft',
    battlegroundPolicy: 'freeform',
    isCurrent: false,
    isEnabled: true,
    showGrid: true,
    snapToGrid: true,
    geometryVersion: version,
    stateVersion: 1,
    createdAt: 1,
    updatedAt: 2,
    canEdit: true,
    boards: [],
    elements: [],
    enclosures: [],
  };
}

describe('GameSceneEditorDocument', () => {
  it('грузит геометрию, сохраняет версию и уводит в карточку игры', async () => {
    const getGeometry = vi.fn(async () => geometry(1));
    const save = vi.fn(async () => ({ geometryVersion: 2 }));
    registerGameSceneApi({ getGeometry, save } as unknown as IGameSceneApi);
    const push = vi.fn(async () => undefined);
    const router = { push } as unknown as Router;
    const document = new GameSceneEditorDocument(20, router);

    const detail = await document.load();
    expect(detail.version).toBe(1);
    expect(detail.name).toBe('Мельница');

    getGeometry.mockResolvedValue(geometry(2));
    const saved = await document.saveGeometry(20, 1, {
      name: 'Мельница',
      description: '',
      resolution: 64,
      schemaVersion: 1,
      lighting: 'day',
      weather: 'none',
      boards: [],
      elements: [],
      enclosures: [],
    });
    expect(save).toHaveBeenCalledWith({
      sceneId: 20,
      expectedGeometryVersion: 1,
      scene: expect.objectContaining({ name: 'Мельница' }),
    });
    expect(saved.version).toBe(2);

    await document.archive();
    expect(push).toHaveBeenCalledWith({
      name: 'GameSceneDetail',
      params: { id: 5, sceneId: 20 },
    });
  });

  it('пускает в редактор в расстановке и в игре', async () => {
    registerGameSceneApi({
      getGeometry: vi.fn(async () => ({ ...geometry(1), status: 'preparing' })),
    } as unknown as IGameSceneApi);

    await expect(new GameSceneEditorDocument(20, {} as Router).load()).resolves.toMatchObject({
      id: 20,
      name: 'Мельница',
    });
  });

  it('не открывает завершённую сцену', async () => {
    registerGameSceneApi({
      getGeometry: vi.fn(async () => ({ ...geometry(1), status: 'finished' })),
    } as unknown as IGameSceneApi);

    const document = new GameSceneEditorDocument(20, {} as Router);

    await expect(document.load()).rejects.toThrow('Завершённую сцену нельзя редактировать');
  });
});
