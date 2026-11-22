import { describe, expect, it } from 'vitest';
import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import { SceneWaterObstacleService } from '@/modules/Roleplay/Scene/Service/SceneWaterObstacleService';

const element = (id: number, shape: SceneShape, props: SceneElementProps = {}): SceneElement => ({
  id,
  boardId: 1,
  kind: 'decor',
  shape,
  props,
  sortOrder: id,
  targetBoardId: null,
  asset: null,
});

const water = (): SceneElement => ({
  ...element(1, { type: 'rect', x: 0, y: 0, w: 400, h: 300 }),
  kind: 'terrain',
  props: { kind: 'water' },
});

const service = new SceneWaterObstacleService();

describe('SceneWaterObstacleService', () => {
  it('берёт круг из явного основания декора', () => {
    const boulder = element(
      7,
      { type: 'point', x: 120, y: 140 },
      {
        footprint: { shape: 'circle', radius: 24, offset: [4, -2] },
      },
    );

    expect(service.collect([water(), boulder], water(), 64)).toEqual([
      { center: [124, 138], radius: 24, phase: expect.any(Number) },
    ]);
  });

  it('без явного основания считает круг из масштаба и baseRadius', () => {
    const boulder = element(7, { type: 'point', x: 120, y: 140 }, { scale: 50, baseRadius: 40 });

    expect(service.collect([water(), boulder], water(), 64)[0]?.radius).toBeCloseTo(12.8);
  });

  it('полигон сводит к описанной окружности', () => {
    const points: ScenePoint[] = [
      [-20, -20],
      [20, -20],
      [20, 20],
      [-20, 20],
    ];
    const boulder = element(
      7,
      { type: 'point', x: 120, y: 120 },
      {
        footprint: { shape: 'polygon', points },
      },
    );

    const obstacle = service.collect([water(), boulder], water(), 64)[0];
    expect(obstacle?.center[0]).toBeCloseTo(120);
    expect(obstacle?.center[1]).toBeCloseTo(120);
    expect(obstacle?.radius).toBeCloseTo(Math.hypot(20, 20));
  });

  it('отсекает декор далеко от воды и роботов не-декор', () => {
    const far = element(
      8,
      { type: 'point', x: 1000, y: 1000 },
      {
        footprint: { shape: 'circle', radius: 10 },
      },
    );
    const wall: SceneElement = { ...element(9, { type: 'rect', x: 100, y: 100, w: 20, h: 20 }), kind: 'obstacle' };

    expect(service.collect([water(), far, wall], water(), 64)).toEqual([]);
  });

  it('ограничивает число кругов юниформой', () => {
    const decor = Array.from({ length: SCENE_WATER_OBSTACLES.limit + 4 }, (_, index) =>
      element(
        index + 10,
        { type: 'point', x: 40 + index * 12, y: 60 },
        {
          footprint: { shape: 'circle', radius: 4 },
        },
      ),
    );

    expect(service.collect([water(), ...decor], water(), 64)).toHaveLength(SCENE_WATER_OBSTACLES.limit);
  });
});
