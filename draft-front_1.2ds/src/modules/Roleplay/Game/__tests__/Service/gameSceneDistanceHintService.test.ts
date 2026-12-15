import { describe, expect, it } from 'vitest';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import { GameSceneDistanceHintService } from '@/modules/Roleplay/Game/Service/GameSceneDistanceHintService';

const service = new GameSceneDistanceHintService();
const RESOLUTION = 64;

function piece(overrides: Partial<GamePiece> = {}): GamePiece {
  return {
    id: 1,
    pieceKind: 'character',
    actorKind: 'character',
    actorId: 10,
    rosterId: 100,
    objectTemplateId: null,
    label: '',
    boardId: 1,
    x: 0,
    y: 0,
    surfaceLevel: 0,
    facing: 0,
    radius: 32,
    clearanceRadius: 16,
    height: null,
    tint: null,
    isPlaced: true,
    isHidden: false,
    controlMode: null,
    version: 1,
    canMove: true,
    ...overrides,
  };
}

function hints(pieces: GamePiece[]) {
  return service.getHints({
    point: [0, 0],
    boardId: 1,
    surfaceLevel: 0,
    draggedPieceId: 1,
    radius: 32,
    pieces,
    resolution: RESOLUTION,
  });
}

describe('GameSceneDistanceHintService', () => {
  it('показывает дистанцию до ближайших фигур, контакт — нулём', () => {
    const result = hints([piece({ id: 1 }), piece({ id: 2, x: 64 }), piece({ id: 3, x: 100 })]);

    expect(result.map((hint) => hint.text)).toEqual(['0', '0.56']);
    expect(result.map((hint) => hint.contact)).toEqual([true, false]);
  });

  it('не смешивает поля и уровни поверхности', () => {
    expect(hints([piece({ id: 1 }), piece({ id: 2, x: 64, boardId: 2 })])).toEqual([]);
    expect(hints([piece({ id: 1 }), piece({ id: 2, x: 64, surfaceLevel: 1 })])).toEqual([]);
  });

  it('оставляет не больше трёх ближайших', () => {
    const result = hints([
      piece({ id: 1 }),
      piece({ id: 2, x: 64 }),
      piece({ id: 3, x: 100 }),
      piece({ id: 4, x: 140 }),
      piece({ id: 5, x: 180 }),
    ]);

    expect(result).toHaveLength(3);
    expect(result.map((hint) => hint.text)).toEqual(['0', '0.56', '1.19']);
  });
});
