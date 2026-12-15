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
    surfaceLevel: 0,
    facing: 0,
    radius: 16,
    clearanceRadius: 8,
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
  it('ведущий ставит любые фигуры в черновике', () => {
    expect(canStartPiecePlacement(piece(), { phase: 'draft', canEdit: true })).toBe(true);
    expect(
      canStartPiecePlacement(piece({ pieceKind: 'object', actorKind: null }), { phase: 'draft', canEdit: true }),
    ).toBe(true);
  });

  it('игрок в черновике не ставит фигуры', () => {
    expect(
      canStartPiecePlacement(piece({ pieceKind: 'character', actorKind: 'character' }), {
        phase: 'draft',
        canEdit: false,
      }),
    ).toBe(false);
  });

  it('в подготовке и в игре игрок ставит только своего персонажа', () => {
    for (const phase of ['preparing', 'active'] as const) {
      expect(
        canStartPiecePlacement(piece({ pieceKind: 'character', actorKind: 'character' }), {
          phase,
          canEdit: false,
        }),
      ).toBe(true);
      expect(canStartPiecePlacement(piece(), { phase, canEdit: false })).toBe(false);
    }
  });

  it('ведущий добавляет и ставит участников во время сцены', () => {
    expect(canStartPiecePlacement(piece(), { phase: 'active', canEdit: true })).toBe(true);
    expect(
      canStartPiecePlacement(piece({ pieceKind: 'character', actorKind: 'character' }), {
        phase: 'active',
        canEdit: true,
      }),
    ).toBe(true);
  });

  it('уже размещённую или неподвижную фигуру ставить нельзя', () => {
    expect(canStartPiecePlacement(piece({ isPlaced: true }), { phase: 'draft', canEdit: true })).toBe(false);
    expect(canStartPiecePlacement(piece({ canMove: false }), { phase: 'draft', canEdit: true })).toBe(false);
  });

  it('в завершённой сцене не ставится никто', () => {
    expect(canStartPiecePlacement(piece(), { phase: 'finished', canEdit: true })).toBe(false);
  });
});
