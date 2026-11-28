import { describe, expect, it } from 'vitest';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import { canStartPiecePlacement } from '@/modules/Roleplay/Game/Service/GameScenePlacementPolicy';

function piece(overrides: Partial<GamePiece> = {}): GamePiece {
  return {
    id: 1,
    pieceKind: 'npc',
    actorKind: 'npc',
    actorId: 3,
    objectTemplateId: null,
    label: 'Стражник',
    boardId: null,
    x: 0,
    y: 0,
    facing: 0,
    radius: 16,
    height: null,
    tint: null,
    isPlaced: false,
    isHidden: false,
    controlMode: 'master',
    version: 1,
    canMove: true,
    ...overrides,
  };
}

describe('canStartPiecePlacement', () => {
  it('в черновике ведущий ставит НПС и объекты', () => {
    expect(canStartPiecePlacement(piece(), { phase: 'draft', canEdit: true })).toBe(true);
    expect(
      canStartPiecePlacement(piece({ pieceKind: 'object', actorKind: null }), { phase: 'draft', canEdit: true }),
    ).toBe(true);
  });

  it('в черновике игрок не ставит фигуры', () => {
    expect(
      canStartPiecePlacement(piece({ pieceKind: 'character', actorKind: 'character' }), {
        phase: 'draft',
        canEdit: false,
      }),
    ).toBe(false);
  });

  it('в подготовке игрок ставит только своего персонажа', () => {
    expect(
      canStartPiecePlacement(piece({ pieceKind: 'character', actorKind: 'character' }), {
        phase: 'preparing',
        canEdit: false,
      }),
    ).toBe(true);
    expect(canStartPiecePlacement(piece(), { phase: 'preparing', canEdit: false })).toBe(false);
  });

  it('уже размещённую или неподвижную фигуру ставить нельзя', () => {
    expect(canStartPiecePlacement(piece({ isPlaced: true }), { phase: 'draft', canEdit: true })).toBe(false);
    expect(canStartPiecePlacement(piece({ canMove: false }), { phase: 'draft', canEdit: true })).toBe(false);
  });

  it('в active новые фигуры не ставятся', () => {
    expect(canStartPiecePlacement(piece(), { phase: 'active', canEdit: true })).toBe(false);
  });
});
