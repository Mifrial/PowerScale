import { describe, expect, it } from 'vitest';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';
import type { SceneStrikeDistanceInput } from '@/modules/Roleplay/Game/Dto/Strike/SceneStrikeDistanceInput';
import { GameSceneStrikeDistanceService } from '@/modules/Roleplay/Game/Service/GameSceneStrikeDistanceService';

const service = new GameSceneStrikeDistanceService();

const BOARD_ID = 1;
const RESOLUTION = 64;

function board(overrides: Partial<SceneBoard> = {}): SceneBoard {
  return {
    id: BOARD_ID,
    name: 'Ground',
    sortOrder: 0,
    baseFile: null,
    boundWidth: 640,
    boundHeight: 480,
    occupancyCell: 16,
    zQuantum: 16,
    gridStep: 32,
    ...overrides,
  };
}

function enclosure(overrides: Partial<SceneEnclosure> = {}): SceneEnclosure {
  return {
    id: 1,
    parentBoardId: BOARD_ID,
    childBoardId: BOARD_ID + 1,
    footprint: { type: 'rect', x: 0, y: 0, w: 320, h: 240 },
    elevation: 128,
    label: null,
    sortOrder: 0,
    ...overrides,
  };
}

function piece(overrides: Partial<GamePiece> = {}): GamePiece {
  return {
    id: 1,
    pieceKind: 'character',
    actorKind: 'character',
    actorId: 10,
    rosterId: 100,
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

function element(overrides: Partial<SceneElement> = {}): SceneElement {
  return {
    id: 1,
    boardId: BOARD_ID,
    kind: 'terrain',
    shape: { type: 'rect', x: 0, y: 0, w: 1000, h: 800 },
    props: {},
    sortOrder: 0,
    targetBoardId: null,
    asset: null,
    ...overrides,
  };
}

const INITIATOR = 'character:100' as CombatEntityKey;
const TARGET = 'character:200' as CombatEntityKey;

function opening(overrides: Partial<SceneElement> = {}): SceneElement {
  return element({
    id: 10,
    kind: 'opening',
    shape: { type: 'rect', x: 100, y: 80, w: 40, h: 40 },
    props: { kind: 'teleport' },
    targetBoardId: BOARD_ID + 1,
    ...overrides,
  });
}

/** Стена поперёк линии между фигурами. */
function wall(overrides: Partial<SceneElement> = {}): SceneElement {
  return element({
    id: 30,
    kind: 'obstacle',
    shape: {
      type: 'wall',
      points: [
        [150, 0],
        [150, 400],
      ],
      width: 16,
    },
    props: { height: 128, blocksMovement: true, blocksVision: true },
    ...overrides,
  });
}

/** Дверь или окно в той же стене. */
function door(overrides: Partial<SceneElement> = {}): SceneElement {
  return element({
    id: 31,
    kind: 'opening',
    shape: {
      type: 'wall',
      points: [
        [150, 80],
        [150, 120],
      ],
      width: 16,
    },
    props: { kind: 'door', state: 'open', sill: 0, lintel: 0, blocksVision: true },
    ...overrides,
  });
}

function input(
  attacker: GamePiece,
  defender: GamePiece,
  overrides: Partial<SceneStrikeDistanceInput> = {},
): SceneStrikeDistanceInput {
  return {
    pieces: [attacker, defender],
    boards: [board(), board({ id: BOARD_ID + 1, name: 'Upper' })],
    elements: [element()],
    enclosures: [],
    resolution: RESOLUTION,
    initiatorKey: INITIATOR,
    targetKey: TARGET,
    ...overrides,
  };
}

function defender(overrides: Partial<GamePiece> = {}): GamePiece {
  return piece({ id: 2, rosterId: 200, x: 100, ...overrides });
}

describe('GameSceneStrikeDistanceService', () => {
  it('вплотную даёт ноль', () => {
    const resolution = service.resolve(input(piece({ radius: 32 }), defender({ x: 0, radius: 32 })));

    expect(resolution.distance?.units).toBe(0);
    expect(resolution.reason).toBeNull();
  });

  it('центры на одну ипари при радиусах по половине — ноль', () => {
    const resolution = service.resolve(input(piece({ radius: 32 }), defender({ x: RESOLUTION, radius: 32 })));

    expect(resolution.distance?.units).toBe(0);
    expect(resolution.distance?.ipari).toEqual({ base: 0, size: 0 });
  });

  it('вычитает оба радиуса и переводит в ипари', () => {
    const resolution = service.resolve(input(piece({ radius: 10 }), defender({ x: 100, radius: 20 })));

    expect(resolution.distance?.units).toBe(70);
    expect(resolution.distance?.ipari).toEqual({ base: 35, size: -5 });
  });

  it('учитывает высоту поверхности под целью', () => {
    const elements = [
      element(),
      element({
        id: 2,
        kind: 'support',
        shape: { type: 'rect', x: 0, y: 0, w: 200, h: 200 },
        props: { kind: 'roof', walkable: true, elevation: 128 },
      }),
    ];
    const resolution = service.resolve(
      input(piece({ x: 100, y: 100 }), defender({ x: 100, y: 100, surfaceLevel: 1 }), { elements }),
    );

    expect(resolution.distance?.units).toBe(128);
  });

  it('считает 3D-отрезок, а не только горизонталь', () => {
    const elements = [
      element(),
      element({
        id: 2,
        kind: 'support',
        shape: { type: 'rect', x: 200, y: 0, w: 200, h: 200 },
        props: { kind: 'roof', walkable: true, elevation: 128 },
      }),
    ];
    const resolution = service.resolve(
      input(piece({ x: 0, y: 100 }), defender({ x: 300, y: 100, surfaceLevel: 1 }), { elements }),
    );

    expect(resolution.distance?.units).toBe(Math.round(Math.hypot(300, 128)));
  });

  it('округляет до целых единиц сцены', () => {
    const resolution = service.resolve(input(piece(), defender({ x: 30, y: 40 })));

    expect(resolution.distance?.units).toBe(50);
  });

  it('поглощает край ближе контактной зоны', () => {
    const resolution = service.resolve(input(piece(), defender({ x: 15 })));
    const edge = service.resolve(input(piece(), defender({ x: 16 })));

    expect(resolution.distance?.units).toBe(0);
    expect(resolution.distance?.ipari).toEqual({ base: 0, size: 0 });
    expect(edge.distance?.units).toBe(16);
  });

  it('переводит единицы в ипари на разрешениях 32/64/128', () => {
    const attacker = piece();
    const target = defender({ x: 40 });

    expect(service.resolve(input(attacker, target, { resolution: 32 })).distance?.ipari).toEqual({
      base: 5,
      size: -2,
    });
    expect(service.resolve(input(attacker, target, { resolution: 64 })).distance?.ipari).toEqual({
      base: 5,
      size: -3,
    });
    expect(service.resolve(input(attacker, target, { resolution: 128 })).distance?.ipari).toEqual({
      base: 5,
      size: -4,
    });
  });

  it('разные корни без парного проёма — отказ, а не «примерно ноль»', () => {
    const resolution = service.resolve(input(piece(), defender({ boardId: BOARD_ID + 1 })));

    expect(resolution.distance).toBeNull();
    expect(resolution.reason).toBe('no_portal_path');
  });

  it('вложенные поля общего корня считаются прямым 3D-отрезком', () => {
    const resolution = service.resolve(
      input(piece({ x: 100, y: 100 }), defender({ boardId: BOARD_ID + 1, x: 100, y: 100 }), {
        enclosures: [enclosure()],
      }),
    );

    expect(resolution.reason).toBeNull();
    expect(resolution.distance?.path).toBe('direct');
    expect(resolution.distance?.portalKind).toBeNull();
    expect(resolution.distance?.units).toBe(Math.round(Math.hypot(50, 50, 128)));
  });

  it('разные корни считаются суммой через телепорт', () => {
    const elements = [
      element(),
      opening(),
      opening({
        id: 11,
        boardId: BOARD_ID + 1,
        shape: { type: 'rect', x: 200, y: 180, w: 40, h: 40 },
        targetBoardId: BOARD_ID,
      }),
    ];
    const resolution = service.resolve(
      input(piece({ x: 0, y: 0, radius: 32 }), defender({ boardId: BOARD_ID + 1, x: 400, y: 400, radius: 32 }), {
        elements,
      }),
    );

    expect(resolution.reason).toBeNull();
    expect(resolution.distance?.path).toBe('portal');
    expect(resolution.distance?.portalKind).toBe('teleport');
    expect(resolution.distance?.units).toBe(Math.round(Math.hypot(120, 100) + Math.hypot(180, 200) - 64));
  });

  it('между корнями берётся кратчайшая пара проёмов', () => {
    const elements = [
      element(),
      opening({ id: 10, shape: { type: 'rect', x: 600, y: 380, w: 40, h: 40 } }),
      opening({ id: 11, shape: { type: 'rect', x: 80, y: 80, w: 40, h: 40 } }),
      opening({
        id: 20,
        boardId: BOARD_ID + 1,
        shape: { type: 'rect', x: 600, y: 380, w: 40, h: 40 },
        targetBoardId: BOARD_ID,
      }),
      opening({
        id: 21,
        boardId: BOARD_ID + 1,
        shape: { type: 'rect', x: 80, y: 80, w: 40, h: 40 },
        targetBoardId: BOARD_ID,
      }),
    ];
    const resolution = service.resolve(
      input(piece({ x: 0, y: 0, radius: 32 }), defender({ boardId: BOARD_ID + 1, x: 50, y: 50, radius: 32 }), {
        elements,
      }),
    );

    expect(resolution.distance?.path).toBe('portal');
    expect(resolution.distance?.units).toBe(Math.round(Math.hypot(100, 100) + Math.hypot(50, 50) - 64));
  });

  it('поле вне сцены — no_root, а не no_surface', () => {
    const resolution = service.resolve(input(piece(), defender({ boardId: 99 })));

    expect(resolution.distance).toBeNull();
    expect(resolution.reason).toBe('no_root');
  });

  it('неразмещённая фигура — отказ, а не дистанция', () => {
    const resolution = service.resolve(input(piece({ isPlaced: false }), defender()));

    expect(resolution.distance).toBeNull();
    expect(resolution.reason).toBe('piece_not_placed');
  });

  it('фигура без поля — отказ', () => {
    const resolution = service.resolve(input(piece(), defender({ boardId: null })));

    expect(resolution.distance).toBeNull();
    expect(resolution.reason).toBe('piece_not_placed');
  });

  it('неизвестный ключ — отказ', () => {
    const resolution = service.resolve(input(piece(), defender(), { targetKey: 'npc:999' as CombatEntityKey }));

    expect(resolution.distance).toBeNull();
    expect(resolution.reason).toBe('piece_not_found');
  });

  it('находит НПС по id и не путает фигуры между собой', () => {
    const npc = piece({ id: 3, pieceKind: 'npc', actorKind: 'npc', actorId: 20, rosterId: 20, x: 64 });
    const resolution = service.resolve(input(piece(), npc, { targetKey: 'npc:20' as CombatEntityKey }));

    expect(resolution.reason).toBeNull();
    expect(resolution.distance?.units).toBe(64);
  });

  it('отсутствие отметки поверхности — отказ', () => {
    const resolution = service.resolve(input(piece(), defender({ surfaceLevel: 5 })));

    expect(resolution.distance).toBeNull();
    expect(resolution.reason).toBe('no_surface');
  });

  it('элементы чужого поля не участвуют в высоте', () => {
    const elements: SceneElement[] = [
      element(),
      element({
        id: 2,
        boardId: BOARD_ID + 1,
        kind: 'support',
        shape: { type: 'rect', x: 0, y: 0, w: 500, h: 500 },
        props: { kind: 'roof', walkable: true, elevation: 256 },
      }),
    ];
    const resolution = service.resolve(input(piece(), defender({ x: 64 }), { elements }));

    expect(resolution.distance?.units).toBe(64);
  });

  it('глухая стена на одном поле блокирует линию', () => {
    const resolution = service.resolve(
      input(piece({ x: 100, y: 100, height: 64 }), defender({ x: 200, y: 100, height: 64 }), {
        elements: [element(), wall()],
      }),
    );

    expect(resolution.distance).toBeNull();
    expect(resolution.reason).toBe('wall_blocked');
  });

  it('открытая дверь пропускает линию', () => {
    const resolution = service.resolve(
      input(piece({ x: 100, y: 100, height: 64 }), defender({ x: 200, y: 100, height: 64 }), {
        elements: [element(), wall(), door({ props: { kind: 'door', state: 'open', blocksVision: true } })],
      }),
    );

    expect(resolution.reason).toBeNull();
    expect(resolution.distance?.units).toBe(100);
  });

  it('закрытая дверь блокирует линию', () => {
    const resolution = service.resolve(
      input(piece({ x: 100, y: 100, height: 64 }), defender({ x: 200, y: 100, height: 64 }), {
        elements: [element(), wall(), door({ props: { kind: 'door', state: 'closed', blocksVision: true } })],
      }),
    );

    expect(resolution.distance).toBeNull();
    expect(resolution.reason).toBe('wall_blocked');
  });

  it('закрытая стеклянная дверь линию пропускает', () => {
    const resolution = service.resolve(
      input(piece({ x: 100, y: 100, height: 64 }), defender({ x: 200, y: 100, height: 64 }), {
        elements: [element(), wall(), door({ props: { kind: 'door', state: 'closed', blocksVision: false } })],
      }),
    );

    expect(resolution.reason).toBeNull();
    expect(resolution.distance?.units).toBe(100);
  });

  it('окно пропускает между подоконником и перемычкой', () => {
    const resolution = service.resolve(
      input(piece({ x: 100, y: 100, height: 64 }), defender({ x: 200, y: 100, height: 64 }), {
        elements: [
          element(),
          wall(),
          door({ props: { kind: 'window', state: 'closed', sill: 40, lintel: 120, blocksVision: false } }),
        ],
      }),
    );

    expect(resolution.reason).toBeNull();
    expect(resolution.distance?.units).toBe(100);
  });

  it('окно ниже подоконника и выше перемычки линию не пропускает', () => {
    const below = service.resolve(
      input(piece({ x: 100, y: 100, height: 64 }), defender({ x: 200, y: 100, height: 64 }), {
        elements: [
          element(),
          wall(),
          door({ props: { kind: 'window', state: 'closed', sill: 80, lintel: 200, blocksVision: false } }),
        ],
      }),
    );
    const above = service.resolve(
      input(piece({ x: 100, y: 100, height: 64 }), defender({ x: 200, y: 100, height: 64 }), {
        elements: [
          element(),
          wall(),
          door({ props: { kind: 'window', state: 'closed', sill: 0, lintel: 20, blocksVision: false } }),
        ],
      }),
    );

    expect(below.reason).toBe('wall_blocked');
    expect(above.reason).toBe('wall_blocked');
  });

  it('плита этажа блокирует линию, колодец — пропускает', () => {
    const boards = [board(), board({ id: BOARD_ID + 1, name: 'Upper' })];
    const enclosures = [enclosure({ elevation: 128, footprint: { type: 'rect', x: 0, y: 0, w: 640, h: 480 } })];
    const floors = [element(), element({ id: 2, boardId: BOARD_ID + 1 })];
    const hole = opening({
      id: 40,
      boardId: BOARD_ID + 1,
      shape: { type: 'rect', x: 80, y: 80, w: 40, h: 40 },
      props: { kind: 'stairs', state: 'open' },
      targetBoardId: null,
    });
    const attacker = piece({ x: 100, y: 100, boardId: BOARD_ID + 1, height: 64 });
    const target = defender({ x: 100, y: 100, height: 64 });

    const blocked = service.resolve(input(attacker, target, { boards, enclosures, elements: floors }));
    const throughHole = service.resolve(input(attacker, target, { boards, enclosures, elements: [...floors, hole] }));

    expect(blocked.distance).toBeNull();
    expect(blocked.reason).toBe('wall_blocked');
    expect(throughHole.reason).toBeNull();
    expect(throughHole.distance?.units).toBeGreaterThan(0);
  });
});
