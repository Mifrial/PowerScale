import { describe, expect, it } from 'vitest';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import { GameScenePathClearanceService } from '@/modules/Roleplay/Game/Service/GameScenePathClearanceService';

function piece(overrides: Partial<GamePiece> = {}): GamePiece {
  return {
    id: 2,
    pieceKind: 'npc',
    actorKind: 'npc',
    actorId: 2,
    rosterId: 2,
    objectTemplateId: null,
    label: 'Страж',
    boardId: 1,
    x: 64,
    y: 50,
    surfaceLevel: 0,
    facing: 0,
    radius: 32,
    clearanceRadius: 16,
    height: null,
    tint: null,
    isPlaced: true,
    isHidden: false,
    controlMode: 'master',
    version: 1,
    canMove: true,
    ...overrides,
  };
}

describe('GameScenePathClearanceService', () => {
  const service = new GameScenePathClearanceService();
  const base = {
    from: [0, 0] as [number, number],
    to: [0, 100] as [number, number],
    boardId: 1,
    surfaceLevel: 0,
    radius: 32,
    pieceId: 1,
    pieces: [] as GamePiece[],
  };

  it('отклоняет отрезок, проходящий сквозь фигуру', () => {
    expect(service.clears({ ...base, pieces: [piece({ x: 50 })] })).toBe(false);
  });

  it('разрешает касание: расстояние ровно в сумму радиусов', () => {
    expect(service.clears({ ...base, pieces: [piece({ x: 64 })] })).toBe(true);
  });

  it('не трогает фигуру на другом поле или уровне', () => {
    const pieces = [piece({ boardId: 2 }), piece({ surfaceLevel: 1 })];

    expect(service.clears({ ...base, pieces })).toBe(true);
  });

  it('не считает саму движимую фигуру', () => {
    expect(service.clears({ ...base, pieces: [piece({ id: 1, x: 0 })] })).toBe(true);
  });

  it('проверяет вырожденный отрезок как точку', () => {
    expect(service.clears({ ...base, from: [50, 50], to: [50, 50], pieces: [piece({ x: 50, y: 50 })] })).toBe(false);
  });
});
