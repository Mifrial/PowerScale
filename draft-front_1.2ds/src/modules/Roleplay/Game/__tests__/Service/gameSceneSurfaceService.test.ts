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
});
