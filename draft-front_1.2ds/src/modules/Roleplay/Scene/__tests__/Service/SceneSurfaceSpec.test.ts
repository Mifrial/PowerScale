import { describe, expect, it } from 'vitest';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import {
  sceneSurfaceSpecOf,
  sceneSurfaceTopAt,
  surfaceIsRoofAt,
} from '@/modules/Roleplay/Scene/Service/SceneSurfaceSpec';

const element = (overrides: Partial<SceneElement>): SceneElement => ({
  id: 1,
  boardId: 1,
  kind: 'obstacle',
  shape: { type: 'rect', x: 0, y: 0, w: 100, h: 100 },
  props: {},
  sortOrder: 1,
  targetBoardId: null,
  asset: null,
  ...overrides,
});

describe('SceneSurfaceSpec', () => {
  it('низкая мебель по умолчанию даёт поверхность на своей верхушке', () => {
    const table = element({ props: { kind: 'table', height: 51 } });
    const spec = sceneSurfaceSpecOf(table, [], 64);

    expect(spec.walkable).toBe(true);
    expect(spec.elevation).toBe(51);
    expect(spec.body).toEqual({ bottom: 0, top: 51 });
    expect(spec.underPass).toBe(false);
    expect(spec.speed).toBeLessThan(100);
  });

  it('высокая мебель поверхностью не становится', () => {
    expect(sceneSurfaceSpecOf(element({ props: { kind: 'wardrobe', height: 128 } }), [], 64).walkable).toBe(false);
  });

  it('произвольному препятствию достаточно climbable, новый тип не нужен', () => {
    const crate = element({ props: { kind: 'my_new_crate', height: 48, climbable: true, speed: 70 } });
    const spec = sceneSurfaceSpecOf(crate, [], 64);

    expect(spec.walkable).toBe(true);
    expect(spec.elevation).toBe(48);
    expect(spec.speed).toBe(70);
  });

  it('явный climbable: false запрещает поверхность у мебели', () => {
    const table = element({ props: { kind: 'table', height: 51, climbable: false } });

    expect(sceneSurfaceSpecOf(table, [], 64).walkable).toBe(false);
  });

  it('у съезда верхушка меняется вдоль марша', () => {
    const ramp = element({
      kind: 'support',
      props: { kind: 'ramp', elevation: 64, height: 16, speed: 100 },
      shape: { type: 'rect', x: 0, y: 0, w: 256, h: 128 },
    });
    const spec = sceneSurfaceSpecOf(ramp, [ramp], 64);

    expect(spec.slope).not.toBeNull();
    expect(spec.entry).toBe('ramp');
    expect(sceneSurfaceTopAt(spec, [256, 64])).toBeCloseTo(64, 0);
  });

  it('лестница под крышей не считается крышей, даже если отметки совпадают', () => {
    const stairs = element({
      id: 26,
      boardId: 1,
      kind: 'support',
      props: { kind: 'stairs', elevation: 128, height: 16, rotation: 180 },
      shape: { type: 'rect', x: 3039, y: 1927, w: 88, h: 522 },
    });
    const roof = element({
      id: 45,
      boardId: 2,
      kind: 'support',
      props: { kind: 'roof', elevation: 128, height: 16, walkable: true },
      shape: { type: 'rect', x: 232, y: 232, w: 944, h: 752 },
    });
    const elements = [stairs, roof];

    // Фигура стоит на лестнице первого этажа; крыша второго её накрывает.
    expect(surfaceIsRoofAt(elements, 1, [3072, 2112], 128, 64)).toBe(false);
    // На самой крыше — true, она скрывается при выключенном тумблере.
    expect(surfaceIsRoofAt(elements, 2, [500, 500], 128, 64)).toBe(true);
  });
});
