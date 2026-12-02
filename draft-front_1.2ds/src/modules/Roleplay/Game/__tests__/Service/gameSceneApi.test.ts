import { describe, expect, it, vi } from 'vitest';
import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import { GameSceneApi } from '@/modules/Roleplay/Game/Service/GameSceneApi';
import { GameSceneChangeParser } from '@/modules/Roleplay/Game/Service/GameSceneChangeParser';

interface CapturedAction {
  action: string;
  payload: unknown;
}

function apiWith(data: unknown): { api: GameSceneApi; calls: CapturedAction[] } {
  const calls: CapturedAction[] = [];
  const engine = {
    runAction: vi.fn(async (action: string, payload: unknown) => {
      calls.push({ action, payload });

      return { data, error: null };
    }),
  } as unknown as Engine;

  return { api: new GameSceneApi(engine), calls };
}

describe('GameSceneApi', () => {
  it('передаёт ids только когда список задан', async () => {
    const { api, calls } = apiWith({ sceneId: 5, pieces: [] });

    await api.getPieces(5);
    await api.getPieces(5, [1, 2]);

    expect(calls[0]).toEqual({ action: 'game.sceneGetPieces', payload: { sceneId: 5 } });
    expect(calls[1]).toEqual({ action: 'game.sceneGetPieces', payload: { sceneId: 5, ids: [1, 2] } });
  });

  it('не шлёт facing, если поворот не меняется', async () => {
    const { api, calls } = apiWith({ piece: {} });

    await api.movePiece({ pieceId: 9, expectedPieceVersion: 2, boardId: 1, x: 10, y: 20 });
    await api.movePiece({ pieceId: 9, expectedPieceVersion: 2, boardId: 1, x: 10, y: 20, facing: 45 });

    expect(calls[0].payload).toEqual({
      pieceId: 9,
      expectedPieceVersion: 2,
      boardId: 1,
      x: 10,
      y: 20,
    });
    expect(calls[1].payload).toMatchObject({ facing: 45 });
  });

  it('округляет дробную точку холста до целых координат сцены', async () => {
    const { api, calls } = apiWith({ piece: {} });

    await api.movePiece({
      pieceId: 9,
      expectedPieceVersion: 2,
      boardId: 1,
      x: 2749.7194971572976,
      y: 2365.046020847061,
      facing: 44.6,
    });

    expect(calls[0].payload).toMatchObject({ x: 2750, y: 2365, facing: 45 });
  });

  it('переводит отказ конверта в GameApiError', async () => {
    const engine = {
      runAction: vi.fn(async () => ({
        data: null,
        error: { code: 'GAME_CONFLICT', message: 'stale', details: { currentGeometryVersion: 4 } },
      })),
    } as unknown as Engine;
    const api = new GameSceneApi(engine);

    await expect(api.getGeometry(1)).rejects.toMatchObject({
      name: 'GameApiError',
      code: 'GAME_CONFLICT',
      details: { currentGeometryVersion: 4 },
    });
  });
});

describe('GameSceneChangeParser', () => {
  it('разбирает дескриптор и отбрасывает битые id', () => {
    const parser = new GameSceneChangeParser();
    const change = parser.parse([
      {
        sceneId: 7,
        geometryVersion: 4,
        stateVersion: 9,
        phase: 'preparing',
        changed: {
          pieces: [101, 'x', 102],
          removed: [99],
          geometry: false,
          phase: true,
          roster: false,
          current: false,
          policy: false,
        },
      },
    ]);

    expect(change).not.toBeNull();
    expect(change?.changed.pieces).toEqual([101, 102]);
    expect(change?.changed.phase).toBe(true);
  });

  it('отбрасывает кадр другой формы', () => {
    const parser = new GameSceneChangeParser();

    expect(parser.parse(null)).toBeNull();
    expect(parser.parse([{ sceneId: 1 }])).toBeNull();
    expect(parser.parse([{ sceneId: 1, geometryVersion: 1, stateVersion: 1, phase: 'bad', changed: {} }])).toBeNull();
  });
});
