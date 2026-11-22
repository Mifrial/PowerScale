import { describe, expect, it } from 'vitest';
import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneElementProps } from '@/modules/Roleplay/Scene/Dto/SceneElementProps';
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
  it('отдаёт полигон основания в мировых координатах', () => {
    const boulder = element(
      7,
      { type: 'point', x: 120, y: 140 },
      {
        footprint: {
          shape: 'polygon',
          points: [
            [-20, -10],
            [30, -10],
            [30, 15],
            [-20, 15],
          ],
        },
      },
    );

    expect(service.collect([water(), boulder], water(), 64)[0]?.points).toEqual([
      [100, 130],
      [150, 130],
      [150, 155],
      [100, 155],
    ]);
  });

  it('без явного основания аппроксимирует видимый круг из масштаба и sightRadius', () => {
    const boulder = element(7, { type: 'point', x: 120, y: 140 }, { scale: 50, sightRadius: 40 });
    const points = service.collect([water(), boulder], water(), 64)[0]?.points ?? [];
    const distances = points.map((point) => Math.hypot(point[0] - 120, point[1] - 140));

    expect(points).toHaveLength(16);
    expect(Math.max(...distances)).toBeCloseTo(12.8);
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

  it('ограничивает число оснований', () => {
    const elements = Array.from({ length: SCENE_WATER_OBSTACLES.limit + 4 }, (_, index) =>
      element(
        index + 10,
        { type: 'point', x: 40 + index * 12, y: 60 },
        {
          footprint: { shape: 'circle', radius: 4 },
        },
      ),
    );

    expect(service.collect([water(), ...elements], water(), 64)).toHaveLength(SCENE_WATER_OBSTACLES.limit);
  });
});
