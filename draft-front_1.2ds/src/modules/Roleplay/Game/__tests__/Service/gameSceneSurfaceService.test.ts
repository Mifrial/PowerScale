import { describe, expect, it } from 'vitest';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';

const service = new GameSceneSurfaceService();

const element = (overrides: Partial<SceneElement>): SceneElement => ({
  id: 1,
  boardId: 1,
  kind: 'terrain',
  shape: { type: 'rect', x: 0, y: 0, w: 1000, h: 800 },
  props: {},
  sortOrder: 0,
  targetBoardId: null,
  asset: null,
  ...overrides,
});

describe('GameSceneSurfaceService', () => {
  it('считает пол уровнем ноль', () => {
    expect(service.levels([element({})], [500, 400])).toEqual([0]);
  });

  it('опускает пол под водой', () => {
    expect(service.levels([element({ props: { kind: 'water', depth: 96 } })], [500, 400])).toEqual([-96]);
  });

  it('добавляет проходимую крышу как следующий уровень', () => {
    const elements = [
      element({}),
      element({
        id: 2,
        kind: 'support',
        shape: { type: 'rect', x: 100, y: 100, w: 800, h: 600 },
        props: { kind: 'roof', walkable: true, elevation: 128 },
      }),
      element({
        id: 3,
        kind: 'support',
        props: { kind: 'roof', walkable: false, elevation: 128 },
      }),
    ];

    expect(service.levels(elements, [500, 400])).toEqual([0, 128]);
    expect(service.elevationAt(elements, [500, 400], 1)).toBe(128);
    expect(service.elevationAt(elements, [500, 400], 2)).toBeNull();
    expect(service.roofs(elements, 1)).toHaveLength(1);
  });

  it('не предлагает крышу вне её пятна', () => {
    const elements = [
      element({}),
      element({
        id: 2,
        kind: 'support',
        shape: { type: 'rect', x: 700, y: 600, w: 200, h: 150 },
        props: { kind: 'roof', walkable: true, elevation: 128 },
      }),
    ];

    expect(service.levels(elements, [100, 100])).toEqual([0]);
  });

  it('скрытая крыша не мешает встать на лестницу на той же отметке', () => {
    const elements = [
      element({}),
      element({
        id: 2,
        kind: 'support',
        shape: { type: 'rect', x: 400, y: 300, w: 100, h: 200 },
        props: { kind: 'stairs', elevation: 128 },
      }),
      element({
        id: 3,
        kind: 'support',
        props: { kind: 'roof', walkable: true, elevation: 128 },
      }),
    ];

    expect(service.levels(elements, [450, 400])).toEqual([0, 128]);
    expect(service.levelAtPoint(elements, 1, [450, 400], false)).toBe(1);
    expect(service.levelAtPoint(elements, 1, [450, 400], true)).toBe(1);
  });

  it('при скрытой крыше без настила клик идёт на пол', () => {
    const elements = [
      element({}),
      element({
        id: 2,
        kind: 'support',
        props: { kind: 'roof', walkable: true, elevation: 128 },
      }),
    ];

    expect(service.levelAtPoint(elements, 1, [500, 400], false)).toBe(0);
    expect(service.levelAtPoint(elements, 1, [500, 400], true)).toBe(1);
  });

  it('не берёт настил чужого поля', () => {
    const elements = [
      element({}),
      element({
        id: 2,
        boardId: 2,
        kind: 'support',
        props: { kind: 'stairs', elevation: 128 },
      }),
    ];

    expect(service.levelAtPoint(elements, 1, [500, 400], false)).toBe(0);
  });

  it('добавляет стол как поверхность и позволяет встать на неё', () => {
    const table = element({
      id: 2,
      kind: 'obstacle',
      shape: { type: 'rect', x: 100, y: 100, w: 200, h: 200 },
      props: { kind: 'table', height: 51, blocksMovement: true },
    });
    const elements = [element({}), table];

    expect(service.levels(elements, [200, 200])).toEqual([0, 51]);
    expect(service.elevationAt(elements, [200, 200], 1)).toBe(51);
    expect(service.levelAtPoint(elements, 1, [200, 200], false)).toBe(1);
  });

  it('меняет отметку лестницы вдоль марша, не меняя номер уровня', () => {
    const stairs = element({
      id: 2,
      kind: 'support',
      shape: { type: 'rect', x: 400, y: 300, w: 100, h: 200 },
      props: { kind: 'stairs', elevation: 128, height: 16, rotation: 180 },
    });
    const elements = [element({}), stairs];

    // Низ марша у y = 500, верх — у y = 300; уровень тот же.
    expect(service.levels(elements, [450, 480])).toEqual([0, 128]);
    expect(service.elevationAt(elements, [450, 480], 1)).toBe(13);
    expect(service.elevationAt(elements, [450, 320], 1)).toBe(115);
    expect(service.elevationAt(elements, [450, 300], 1)).toBe(128);
  });

  it('climbable включает верхушку произвольного предмета', () => {
    const crate = element({
      id: 2,
      kind: 'obstacle',
      shape: { type: 'rect', x: 100, y: 100, w: 200, h: 200 },
      props: { kind: 'my_new_crate', height: 60, climbable: true },
    });

    expect(service.levels([element({}), crate], [200, 200])).toEqual([0, 60]);
  });

  it('крышу признаёт только уровнем самой крыши, а не настилом под ней', () => {
    const elements = [
      element({}),
      element({
        id: 2,
        kind: 'support',
        shape: { type: 'rect', x: 400, y: 300, w: 200, h: 200 },
        props: { kind: 'stairs', elevation: 64 },
      }),
      element({
        id: 3,
        kind: 'support',
        props: { kind: 'roof', walkable: true, elevation: 128 },
      }),
    ];

    expect(
      service.levels(
        elements.filter((item) => item.boardId === 1),
        [500, 400],
      ),
    ).toEqual([0, 64, 128]);
    expect(service.onRoof(elements, 1, [500, 400], 2)).toBe(true);
    expect(service.onRoof(elements, 1, [500, 400], 1)).toBe(false);
    expect(service.onRoof(elements, 1, [500, 400], 0)).toBe(false);
  });

  it('крышу не признаёт на чужом поле и без проходимой кровли', () => {
    const elements = [
      element({}),
      element({
        id: 2,
        kind: 'support',
        props: { kind: 'roof', walkable: false, elevation: 128 },
      }),
    ];

    expect(service.onRoof(elements, 1, [500, 400], 1)).toBe(false);
    expect(
      service.onRoof(
        [element({}), element({ id: 2, kind: 'support', props: { kind: 'roof', walkable: true, elevation: 128 } })],
        2,
        [500, 400],
        1,
      ),
    ).toBe(false);
  });
});
