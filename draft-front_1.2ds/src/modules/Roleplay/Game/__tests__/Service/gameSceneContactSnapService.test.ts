import { describe, expect, it } from 'vitest';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import { GameSceneContactSnapService } from '@/modules/Roleplay/Game/Service/GameSceneContactSnapService';

const service = new GameSceneContactSnapService();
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
    x: 100,
    y: 100,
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

function snap(
  point: [number, number],
  options: { target?: GamePiece; pieces?: GamePiece[]; isValid?: (candidate: [number, number]) => boolean } = {},
) {
  const target = options.target ?? piece();
  const pieces = options.pieces ?? [target];

  return service.snap({
    point,
    boardId: 1,
    surfaceLevel: 0,
    draggedPieceId: 99,
    radius: 32,
    pieces,
    resolution: RESOLUTION,
    isValid:
      options.isValid ??
      ((candidate) => pieces.every((other) => Math.hypot(candidate[0] - other.x, candidate[1] - other.y) >= 64)),
  });
}

describe('GameSceneContactSnapService', () => {
  it('притягивает точку чуть снаружи к контакту', () => {
    const result = snap([165, 100]);

    expect(result).toEqual([164, 100]);
    expect(Math.hypot(result![0] - 100, result![1] - 100)).toBe(64);
  });

  it('вытаскивает точку из контактной зоны на окружность', () => {
    const result = snap([52, 100]);

    expect(result).toEqual([36, 100]);
  });

  it('не трогает точку дальше контактной зоны', () => {
    expect(snap([181, 100])).toBeNull();
  });

  it('учитывает поле и уровень поверхности', () => {
    expect(snap([165, 100], { target: piece({ boardId: 2 }) })).toBeNull();
    expect(snap([165, 100], { target: piece({ surfaceLevel: 1 }) })).toBeNull();
  });

  it('не притягивает к объекту без актора', () => {
    expect(snap([165, 100], { target: piece({ actorKind: null }) })).toBeNull();
  });

  it('отказывается, если валидной точки контакта нет', () => {
    expect(snap([165, 100], { isValid: () => false })).toBeNull();
  });

  it('не притягивает сквозь другую фигуру', () => {
    const target = piece();
    const blocker = piece({ id: 2, x: 36, y: 100 });

    expect(
      snap([52, 100], {
        target,
        pieces: [target, blocker],
        isValid: (candidate) =>
          [target, blocker].every((other) => Math.hypot(candidate[0] - other.x, candidate[1] - other.y) >= 64),
      }),
    ).toBeNull();
  });
});
