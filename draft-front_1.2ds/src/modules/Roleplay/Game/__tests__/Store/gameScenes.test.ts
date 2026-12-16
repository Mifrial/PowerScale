import { beforeEach, describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { registerGameSceneApi } from '@/modules/Roleplay/Game/init';
import { mockGameSceneApi } from '@/modules/Roleplay/Game/Mock/mockGameSceneApi';
import { useGameScenesStore } from '@/modules/Roleplay/Game/Store/gameScenes';

describe('gameScenes store', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    registerGameSceneApi(mockGameSceneApi);
  });

  it('копирует локацию, добавляет фигуру и двигает её', async () => {
    const store = useGameScenesStore();
    const geometry = await store.copy({ gameId: 1001, locationId: 1, name: 'Арена' });

    expect(store.sceneId).toBe(geometry.id);
    expect(store.geometry?.name).toBe('Арена');
    expect(store.state?.status).toBe('draft');
    expect(geometry.boards.length).toBeGreaterThan(0);

    const piece = await store.addPiece({
      sceneId: geometry.id,
      expectedStateVersion: store.state!.stateVersion,
      pieceKind: 'object',
      label: 'Телега',
    });
    expect(store.pieces[piece.id]?.label).toBe('Телега');
    expect(store.state?.stateVersion).toBe(2);

    const moved = await store.movePiece({
      pieceId: piece.id,
      expectedPieceVersion: piece.version,
      boardId: geometry.boards[0].id,
      x: 100,
      y: 120,
    });
    const step = geometry.boards[0].gridStep;
    expect(store.pieces[piece.id]?.x).toBe(Math.round(100 / step) * step);
    expect(moved.version).toBe(piece.version + 1);
  });

  it('не привязывает к сетке точку, которую уже поправил магнит', async () => {
    const store = useGameScenesStore();
    const geometry = await store.copy({ gameId: 1002, locationId: 1, name: 'Контакт' });
    const piece = await store.addPiece({
      sceneId: geometry.id,
      expectedStateVersion: store.state!.stateVersion,
      pieceKind: 'object',
      label: 'Манекен',
    });

    await store.movePiece(
      {
        pieceId: piece.id,
        expectedPieceVersion: piece.version,
        boardId: geometry.boards[0].id,
        x: 101,
        y: 117,
      },
      { snapToGrid: false },
    );

    expect(store.pieces[piece.id]?.x).toBe(101);
    expect(store.pieces[piece.id]?.y).toBe(117);
  });

  it('снимает участника вместе с фигурой, а не оставляет призрак', async () => {
    const store = useGameScenesStore();
    const geometry = await store.copy({ gameId: 1004, locationId: 1 });

    await store.setRoster({
      sceneId: geometry.id,
      expectedStateVersion: store.state!.stateVersion,
      roster: [{ kind: 'npc', id: 7 }],
    });
    const pieceId = store.roster[0].id;
    expect(store.pieces[pieceId]).toBeDefined();

    await store.setRoster({
      sceneId: geometry.id,
      expectedStateVersion: store.state!.stateVersion,
      roster: [],
    });

    expect(store.pieces[pieceId]).toBeUndefined();
    expect(store.roster).toHaveLength(0);
  });

  it('применяет SSE-дескриптор: удаляет фигуру и обновляет версии', async () => {
    const store = useGameScenesStore();
    const geometry = await store.copy({ gameId: 1002, locationId: 2 });
    const piece = await store.addPiece({
      sceneId: geometry.id,
      expectedStateVersion: store.state!.stateVersion,
      pieceKind: 'decor',
      label: 'Бочка',
    });

    await store.applyChanged({
      sceneId: geometry.id,
      geometryVersion: 1,
      stateVersion: 9,
      phase: 'preparing',
      changed: {
        pieces: [],
        removed: [piece.id],
        geometry: false,
        phase: false,
        roster: false,
        current: false,
        policy: false,
        fog: false,
      },
    });

    expect(store.pieces[piece.id]).toBeUndefined();
    expect(store.state?.stateVersion).toBe(9);
    expect(store.state?.status).toBe('preparing');
  });

  it('сохраняет наблюдателя тумана при загрузке и сбросе разведанного', async () => {
    const calls: (number | null | undefined)[] = [];
    registerGameSceneApi({
      ...mockGameSceneApi,
      getFog: async (sceneId, observerPieceId) => {
        calls.push(observerPieceId);

        return mockGameSceneApi.getFog(sceneId, observerPieceId);
      },
    });
    const store = useGameScenesStore();
    const geometry = await store.copy({ gameId: 1005, locationId: 1 });

    await store.load(geometry.id, 6);
    await store.resetFog(geometry.id);
    expect(calls).toEqual([6, 6]);

    await store.load(geometry.id);
    expect(calls.at(-1)).toBeNull();
  });

  it('игнорирует кадр чужой сцены и старую версию фигуры', async () => {
    const store = useGameScenesStore();
    const geometry = await store.copy({ gameId: 1003, locationId: 1 });
    const piece = await store.addPiece({
      sceneId: geometry.id,
      expectedStateVersion: store.state!.stateVersion,
      pieceKind: 'decor',
      label: 'Ящик',
    });

    store.applyPiecePatch({ ...piece, label: 'Новое', version: piece.version + 1 });
    store.applyPiecePatch({ ...piece, label: 'Старое', version: piece.version });
    expect(store.pieces[piece.id]?.label).toBe('Новое');

    await store.applyChanged({
      sceneId: geometry.id + 100,
      geometryVersion: 5,
      stateVersion: 50,
      phase: 'active',
      changed: {
        pieces: [piece.id],
        removed: [],
        geometry: true,
        phase: true,
        roster: true,
        current: true,
        policy: false,
        fog: false,
      },
    });
    expect(store.state?.stateVersion).not.toBe(50);
  });
});
