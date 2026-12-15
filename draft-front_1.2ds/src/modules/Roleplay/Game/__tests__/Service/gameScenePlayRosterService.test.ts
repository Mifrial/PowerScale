import { describe, expect, it } from 'vitest';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import { GameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/GameScenePlayRosterService';

function piece(overrides: Partial<GamePiece>): GamePiece {
  return {
    id: 1,
    pieceKind: 'character',
    actorKind: 'character',
    actorId: 10,
    rosterId: 100,
    objectTemplateId: null,
    label: '',
    boardId: null,
    x: 0,
    y: 0,
    surfaceLevel: 0,
    facing: 0,
    radius: 1,
    clearanceRadius: 1,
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

describe('GameScenePlayRosterService', () => {
  const service = new GameScenePlayRosterService();

  it('строит ключи боя по rosterId персонажа и id НПС', () => {
    const keys = service.combatKeys([
      piece({ id: 1, pieceKind: 'character', actorKind: 'character', actorId: 10, rosterId: 100 }),
      piece({ id: 2, pieceKind: 'npc', actorKind: 'npc', actorId: 20, rosterId: 20 }),
      piece({ id: 3, pieceKind: 'object', actorKind: null, actorId: null, rosterId: null }),
    ]);

    expect(keys).toEqual(['character:100', 'npc:20']);
  });

  it('не берёт персонажа без Character id и убирает дубли', () => {
    const keys = service.combatKeys([
      piece({ id: 1, actorId: 10, rosterId: null }),
      piece({ id: 2, rosterId: 100 }),
      piece({ id: 3, rosterId: 100 }),
    ]);

    expect(keys).toEqual(['character:100']);
  });

  it('для НПС без rosterId берёт id из actorId', () => {
    const entry = service.entryOfPiece(piece({ pieceKind: 'npc', actorKind: 'npc', actorId: 20, rosterId: null }));

    expect(entry).toEqual({ kind: 'npc', id: 20 });
  });

  it('в идущую шкалу добавляет только тех, кого в ней нет', () => {
    const missing = service.missingInScale(['character:100', 'npc:20', 'character:300'], ['character:100', 'npc:20']);

    expect(missing).toEqual(['character:300']);
  });

  it('при полном совпадении со шкалой ничего не добавляет', () => {
    const missing = service.missingInScale(['character:100', 'npc:20'], ['npc:20', 'character:100']);

    expect(missing).toEqual([]);
  });
});
