import { describe, expect, it } from 'vitest';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import { GameScenePlacementValidator } from '@/modules/Roleplay/Game/Service/GameScenePlacementValidator';
import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';

const board = (): SceneBoard => ({
  id: 1,
  name: 'Поле',
  sortOrder: 0,
  baseFile: null,
  boundWidth: 1000,
  boundHeight: 800,
  occupancyCell: 16,
  zQuantum: 16,
  gridStep: 64,
});

const element = (overrides: Partial<SceneElement> = {}): SceneElement => ({
  id: 1,
  boardId: 1,
  kind: 'obstacle',
  shape: { type: 'rect', x: 400, y: 400, w: 100, h: 100 },
  props: {},
  sortOrder: 0,
  targetBoardId: null,
  asset: null,
  ...overrides,
});

const piece = (overrides: Partial<GamePiece> = {}): GamePiece => ({
  id: 7,
  pieceKind: 'npc',
  actorKind: 'npc',
  actorId: 3,
  objectTemplateId: null,
  label: 'Стражник',
  boardId: 1,
  x: 500,
  y: 500,
  surfaceLevel: 0,
  facing: 0,
  radius: 16,
  clearanceRadius: 8,
  height: null,
  tint: null,
  isPlaced: true,
  isHidden: false,
  controlMode: 'master',
  version: 1,
  canMove: true,
  ...overrides,
});

const context = (overrides: Partial<Parameters<GameScenePlacementValidator['isValid']>[0]> = {}) => ({
  board: board(),
  elements: [],
  pieces: [piece({ id: 7 })],
  point: [500, 500] as [number, number],
  radius: 16,
  bodyHeight: 64,
  surfaceLevel: 0,
  draggedPieceId: 7,
  allowBlockedPlacement: false,
  canEdit: true,
  phase: 'draft' as const,
  ...overrides,
});

describe('GameScenePlacementValidator', () => {
  const validator = new GameScenePlacementValidator();

  it('пропускает свободную точку', () => {
    expect(validator.isValid(context())).toBe(true);
  });

  it('отвергает точку за краем поля', () => {
    expect(validator.isValid(context({ point: [4, 500] }))).toBe(false);
  });

  it('отвергает пересечение с препятствием', () => {
    const obstacle = element();
    expect(validator.isValid(context({ elements: [obstacle], point: [410, 450] }))).toBe(false);
    expect(validator.isValid(context({ elements: [obstacle], allowBlockedPlacement: true, point: [410, 450] }))).toBe(
      true,
    );
    expect(
      validator.isValid(context({ elements: [element({ props: { blocksMovement: false } })], point: [410, 450] })),
    ).toBe(true);
  });

  it('считает расстояние до угла препятствия, а не запас по осям', () => {
    const obstacle = element();
    expect(validator.isValid(context({ elements: [obstacle], point: [512, 512] }))).toBe(true);
    expect(validator.isValid(context({ elements: [obstacle], point: [510, 510] }))).toBe(false);
  });

  it('проверяет отрезок по габариту движения, а не по базе', () => {
    const top = element({ id: 20, shape: { type: 'rect', x: 120, y: 60, w: 40, h: 20 } });
    const bottom = element({ id: 21, shape: { type: 'rect', x: 120, y: 120, w: 40, h: 20 } });
    const segment = {
      board: board(),
      elements: [top, bottom],
      from: [100, 100] as [number, number],
      to: [164, 100] as [number, number],
      fromLevel: 0,
      toLevel: 0,
      clearanceRadius: 16,
      bodyHeight: 64,
    };

    expect(validator.passesSegment(segment)).toBe(true);
    expect(validator.passesSegment({ ...segment, clearanceRadius: 21 })).toBe(false);

    const narrowTop = element({ id: 22, shape: { type: 'rect', x: 120, y: 80, w: 40, h: 10 } });
    const narrowBottom = element({ id: 23, shape: { type: 'rect', x: 120, y: 110, w: 40, h: 10 } });
    expect(validator.passesSegment({ ...segment, elements: [narrowTop, narrowBottom], clearanceRadius: 8 })).toBe(true);
    expect(validator.passesSegment({ ...segment, elements: [narrowTop, narrowBottom], clearanceRadius: 11 })).toBe(
      false,
    );
  });

  it('пропускает точку в проходе уже базы по габариту движения', () => {
    const top = element({ id: 20, shape: { type: 'rect', x: 100, y: 60, w: 80, h: 20 } });
    const bottom = element({ id: 21, shape: { type: 'rect', x: 100, y: 120, w: 80, h: 20 } });
    const narrow = { elements: [top, bottom], point: [140, 100] as [number, number], radius: 32 };

    expect(validator.isValid(context({ ...narrow, clearanceRadius: 16 }))).toBe(true);
    expect(validator.isValid(context(narrow))).toBe(false);
  });

  it('пропускает открытую дверь в стене', () => {
    const wall = element({
      id: 10,
      shape: {
        type: 'wall',
        width: 16,
        points: [
          [400, 500],
          [600, 500],
        ],
      },
      props: { blocksMovement: true },
    });
    const door = element({
      id: 11,
      kind: 'opening',
      shape: {
        type: 'wall',
        width: 16,
        points: [
          [480, 500],
          [520, 500],
        ],
      },
      props: { kind: 'door', state: 'open' },
    });
    const point: [number, number] = [500, 500];

    expect(validator.isValid(context({ elements: [wall, door], point }))).toBe(true);
    // Центр у самого косяка не проходит: круг тела задевает стену за дверью.
    expect(validator.isValid(context({ elements: [wall, door], point: [505, 500] }))).toBe(false);
    expect(validator.isValid(context({ elements: [wall, door], point: [504, 500] }))).toBe(true);
    expect(
      validator.isValid(
        context({ elements: [wall, element({ ...door, props: { kind: 'door', state: 'closed' } })], point }),
      ),
    ).toBe(false);
  });

  it('пропускает точку ровно на границе стены, как сервер', () => {
    const wall = element({
      id: 10,
      shape: {
        type: 'wall',
        width: 16,
        points: [
          [400, 500],
          [600, 500],
        ],
      },
      props: { blocksMovement: true },
    });

    // 8 — половина толщины стены, 16 — радиус фигуры: ровно 24 сервер
    // считает касанием «в ноль» и пропускает.
    expect(validator.isValid(context({ elements: [wall], point: [500, 524] }))).toBe(true);
    expect(validator.isValid(context({ elements: [wall], point: [500, 523] }))).toBe(false);
  });

  it('отвергает пересечение с другой фигурой', () => {
    expect(validator.isValid(context({ pieces: [piece({ id: 7 }), piece({ id: 8, x: 520, y: 500 })] }))).toBe(false);
  });

  it('препятствие не мешает фигуре на крыше', () => {
    const roof = element({
      id: 2,
      kind: 'support',
      props: { kind: 'roof', walkable: true, elevation: 128 },
    });
    const furniture = element({ props: { blocksMovement: true, height: 120 } });
    expect(validator.isValid(context({ elements: [furniture, roof], point: [410, 450] }))).toBe(false);
    expect(validator.isValid(context({ elements: [furniture, roof], point: [410, 450], surfaceLevel: 1 }))).toBe(true);
    expect(validator.isValid(context({ elements: [furniture, roof], surfaceLevel: 2 }))).toBe(false);
  });

  it('фигуры на разных уровнях не сталкиваются', () => {
    const other = piece({ id: 8, x: 510, y: 500, surfaceLevel: 1 });
    expect(validator.isValid(context({ pieces: [piece({ id: 7 }), other] }))).toBe(true);
    expect(validator.isValid(context({ pieces: [piece({ id: 7 }), other], surfaceLevel: 1 }))).toBe(false);
  });

  it('требует зону расстановки игроку в подготовке', () => {
    const base = context({ canEdit: false, phase: 'preparing' });
    expect(validator.isValid(base)).toBe(false);
    const zone = element({ kind: 'deploy_zone', shape: { type: 'rect', x: 450, y: 450, w: 200, h: 200 } });
    expect(validator.isValid({ ...base, elements: [zone] })).toBe(true);
    expect(validator.isValid({ ...base, elements: [zone], point: [440, 500] })).toBe(false);
  });

  it('позволяет встать на верхушку стола, но не внутрь него', () => {
    const table = element({ props: { kind: 'table', height: 51, blocksMovement: true } });
    const point = [410, 450] as [number, number];
    expect(validator.isValid(context({ elements: [table], point }))).toBe(false);
    expect(validator.isValid(context({ elements: [table], point, surfaceLevel: 1 }))).toBe(true);
  });

  it('climbable позволяет встать на верхушку произвольного препятствия', () => {
    const crate = element({ props: { kind: 'my_new_crate', height: 60, climbable: true, blocksMovement: true } });
    const point = [410, 450] as [number, number];
    expect(validator.isValid(context({ elements: [crate], point, surfaceLevel: 1 }))).toBe(true);
  });
});
