import { describe, expect, it, vi } from 'vitest';
import type { Router } from 'vue-router';
import type { IGameSceneApi } from '@/modules/Roleplay/Game/Interface/IGameSceneApi';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import type { GameSceneState } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneState';
import { registerGameSceneApi } from '@/modules/Roleplay/Game/init';
import { GameSceneEditorDocument } from '@/modules/Roleplay/Game/Service/GameSceneEditorDocument';

function geometry(version: number): GameSceneGeometry {
  return {
    id: 20,
    gameId: 5,
    sourceLocationId: 1,
    sourceVersion: 2,
    name: 'Мельница',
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

  it('не открывает редактор вне черновика', async () => {
    registerGameSceneApi({
      getGeometry: vi.fn(async () => ({ ...geometry(1), status: 'preparing' })),
    } as unknown as IGameSceneApi);

    const document = new GameSceneEditorDocument(20, {} as Router);

    await expect(document.load()).rejects.toThrow('Редактор доступен только в черновике сцены');
  });

  it('ставит НПС кликом: addPiece, movePiece и сообщение странице', async () => {
    const added = { id: 7, version: 1 } as GamePiece;
    const moved = { ...added, boardId: 3, x: 100, y: 200, isPlaced: true, version: 2 } as GamePiece;
    const getState = vi.fn(async () => ({ stateVersion: 9 }) as GameSceneState);
    const addPiece = vi.fn(async () => ({ piece: added, stateVersion: 10 }));
    const movePiece = vi.fn(async () => ({ piece: moved }));
    registerGameSceneApi({ getState, addPiece, movePiece } as unknown as IGameSceneApi);

    const document = new GameSceneEditorDocument(20, {} as Router);
    const changed = vi.fn();
    document.onPieceChanged = changed;
    document.setPendingNpc(4);

    await document.placeToolPoint('piece-npc', [100, 200], 3);

    expect(addPiece).toHaveBeenCalledWith({
      sceneId: 20,
      expectedStateVersion: 9,
      pieceKind: 'npc',
      npcId: 4,
    });
    expect(movePiece).toHaveBeenCalledWith({
      pieceId: 7,
      expectedPieceVersion: 1,
      boardId: 3,
      x: 100,
      y: 200,
    });
    expect(changed).toHaveBeenCalledWith(moved);
  });

  it('убирает неразмещённого НПС, если точка занята', async () => {
    const added = { id: 7, version: 1 } as GamePiece;
    const getState = vi.fn(async () => ({ stateVersion: 9 }) as GameSceneState);
    const addPiece = vi.fn(async () => ({ piece: added, stateVersion: 10 }));
    const movePiece = vi.fn(async () => {
      throw new Error('Game piece overlaps another piece');
    });
    const removePiece = vi.fn(async () => ({ stateVersion: 11 }));
    registerGameSceneApi({ getState, addPiece, movePiece, removePiece } as unknown as IGameSceneApi);

    const document = new GameSceneEditorDocument(20, {} as Router);
    document.setPendingNpc(4);

    await expect(document.placeToolPoint('piece-npc', [100, 200], 3)).rejects.toThrow(
      'Game piece overlaps another piece',
    );
    expect(removePiece).toHaveBeenCalledWith({ pieceId: 7, expectedStateVersion: 10 });
  });

  it('без выбранного НПС клик не создаёт фигуру', async () => {
    const addPiece = vi.fn();
    registerGameSceneApi({ addPiece } as unknown as IGameSceneApi);
    const document = new GameSceneEditorDocument(20, {} as Router);

    await expect(document.placeToolPoint('piece-npc', [100, 200], 3)).rejects.toThrow('Сначала выберите НПС в панели');
    expect(addPiece).not.toHaveBeenCalled();
  });
});
