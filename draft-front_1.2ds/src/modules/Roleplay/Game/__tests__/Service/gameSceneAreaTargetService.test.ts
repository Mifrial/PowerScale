import { describe, expect, it } from 'vitest';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import { GameSceneAreaTargetService } from '@/modules/Roleplay/Game/Service/GameSceneAreaTargetService';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';

const BOARD_ID = 1;
const OTHER_BOARD_ID = 2;
const RESOLUTION = 64;
const service = new GameSceneAreaTargetService();

function board(id: number, name: string): SceneBoard {
  return {
    id,
    name,
    sortOrder: id,
    baseFile: null,
    boundWidth: 640,
    boundHeight: 480,
    occupancyCell: 16,
    zQuantum: 16,
    gridStep: 32,
  };
}

function enclosure(): SceneEnclosure {
  return {
    id: 1,
    parentBoardId: BOARD_ID,
    childBoardId: OTHER_BOARD_ID,
    footprint: { type: 'rect', x: 0, y: 0, w: 320, h: 240 },
    elevation: 128,
    label: null,
    sortOrder: 0,
  };
}

function terrain(boardId: number): SceneElement {
  return {
    id: boardId,
    boardId,
    kind: 'terrain',
    shape: { type: 'rect', x: 0, y: 0, w: 1000, h: 800 },
    props: {},
    sortOrder: 0,
    targetBoardId: null,
    asset: null,
  };
}

function piece(id: number, rosterId: number, overrides: Partial<GamePiece> = {}): GamePiece {
  return {
    id,
    pieceKind: 'character',
    actorKind: 'character',
    actorId: rosterId,
    rosterId,
    objectTemplateId: null,
    label: '',
    boardId: BOARD_ID,
    x: 0,
    y: 0,
    surfaceLevel: 0,
    facing: 0,
    radius: 0,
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

function input(pieces: GamePiece[], size = { base: 25, size: -3 }, direction: number | null = null) {
  return {
    pieces,
    boards: [board(BOARD_ID, 'Ground'), board(OTHER_BOARD_ID, 'Attic')],
    elements: [terrain(BOARD_ID), terrain(OTHER_BOARD_ID)],
    enclosures: [enclosure()],
    resolution: RESOLUTION,
    casterKey: 'character:100' as CombatEntityKey,
    size,
    direction,
  };
}

describe('GameSceneAreaTargetService', () => {
  it('берёт только цели перед кастером в пределах длины', () => {
    const result = service.resolve(
      input([
        piece(1, 100, { x: 0, y: 0 }),
        piece(2, 200, { x: 100, y: 0 }),
        piece(3, 300, { x: -100, y: 0 }),
        piece(4, 400, { x: 0, y: 100 }),
        piece(5, 500, { x: 300, y: 0 }),
      ]),
    );

    expect(result.reason).toBeNull();
    expect(result.keys).toEqual(['character:200']);
  });

  it('не берёт скрытую, неразмещённую и чужую фигуры', () => {
    const result = service.resolve(
      input([
        piece(1, 100, { x: 0, y: 0 }),
        piece(2, 200, { x: 100, y: 0, isHidden: true }),
        piece(3, 300, { x: 100, y: 0, isPlaced: false }),
        piece(4, 400, { x: 100, y: 0, boardId: OTHER_BOARD_ID }),
      ]),
    );

    expect(result.keys).toEqual([]);
  });

  it('возвращает причину, если кастер не размещён', () => {
    const result = service.resolve(input([piece(1, 100, { isPlaced: false })]));

    expect(result.reason).toBe('piece_not_placed');
  });

  it('поворачивает конус по направлению оси в пределах фронтальной арки', () => {
    const scene = input(
      [piece(1, 100, { x: 0, y: 0 }), piece(2, 200, { x: 100, y: 0 }), piece(3, 300, { x: 0, y: 100 })],
      { base: 25, size: -3 },
      45,
    );
    const result = service.resolve(scene);

    expect(result.reason).toBeNull();
    expect(result.keys).toEqual(['character:200', 'character:300']);
  });

  it('прижимает желаемую ось к фронтальной арке в предпросмотре', () => {
    const preview = service.resolvePreview(
      input([piece(1, 100, { x: 0, y: 0, facing: 0 }), piece(2, 200, { x: 0, y: 100 })], { base: 25, size: -3 }, 80),
    );

    expect(preview.reason).toBeNull();
    expect(preview.direction).toBe(45);
    expect(preview.facing).toBe(0);
    expect(preview.maxDeflection).toBe(45);
    expect(preview.points.length).toBeGreaterThan(3);
    expect(preview.guide.length).toBeGreaterThan(4);
    expect(preview.targetPieceIds).toEqual([2]);
    expect(preview.keys).toEqual(['character:200']);
  });
});
