import { describe, expect, it } from 'vitest';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import { SceneCurveService } from '@/modules/Roleplay/Scene/Service/SceneCurveService';
import { SceneRibbonService } from '@/modules/Roleplay/Scene/Service/SceneRibbonService';

const curves = new SceneCurveService();
const service = new SceneRibbonService(curves);

describe('SceneRibbonService', () => {
  it('builds both edges around a straight ribbon', () => {
    const geometry = service.geometry(
      [
        [0, 100],
        [300, 100],
      ],
      curves.normalizeHandles([]),
      [40, 40],
    );

    expect(geometry.left[0][1]).toBeCloseTo(120, 6);
    expect(geometry.right[0][1]).toBeCloseTo(80, 6);
    expect(geometry.left[geometry.left.length - 1][0]).toBeCloseTo(300, 6);
  });

  it('closes the outline with both edges', () => {
    const outline = service.outline(
      [
        [0, 100],
        [300, 100],
      ],
      curves.normalizeHandles([]),
      [40, 40],
    );

    expect(outline.length).toBeGreaterThanOrEqual(4);
  });

  it('measures distance to the ribbon edge', () => {
    const handles = curves.normalizeHandles([]);
    const points: ScenePoint[] = [
      [0, 100],
      [300, 100],
    ];
    const widths = [40, 40];

    expect(service.distance([150, 100], points, handles, widths)).toBe(0);
    expect(service.distance([150, 120], points, handles, widths)).toBe(0);
    expect(service.distance([150, 140], points, handles, widths)).toBe(20);
  });

  it('places the width handle outside the edge by the offset', () => {
    const point = service.widthHandlePoint(
      [
        [0, 100],
        [300, 100],
      ],
      curves.normalizeHandles([]),
      [40, 40],
      0,
      10,
    );

    expect(point).toEqual([0, 130]);
  });

  it('widens the ribbon by the shore padding', () => {
    const geometry = service.geometry(
      [
        [0, 100],
        [300, 100],
      ],
      curves.normalizeHandles([]),
      [40, 40],
      1,
      16,
    );

    expect(geometry.left[0][1]).toBeCloseTo(136, 6);
    expect(geometry.right[0][1]).toBeCloseTo(64, 6);
    expect(geometry.lengths[geometry.lengths.length - 1]).toBeCloseTo(300, 6);
  });

  it('joins a sharp corner with one miter vertex, without a zero-length fan', () => {
    const geometry = service.geometry(
      [
        [0, 0],
        [100, 0],
        [100, 100],
      ],
      curves.normalizeHandles([]),
      [40, 40, 40],
    );

    // Точка излома не дублируется: иначе лента получает веер нулевой длины.
    expect(geometry.center).toHaveLength(3);
    expect(geometry.left).toHaveLength(3);
    // Митра уводит внутренний край внутрь угла, внешний — наружу.
    expect(geometry.left[1][0]).toBeCloseTo(80, 6);
    expect(geometry.left[1][1]).toBeCloseTo(20, 6);
    expect(geometry.right[1][0]).toBeCloseTo(120, 6);
    expect(geometry.right[1][1]).toBeCloseTo(-20, 6);
  });

  it('limits the miter on a hairpin turn instead of producing a needle', () => {
    const geometry = service.geometry(
      [
        [0, 0],
        [100, 0],
        [0, 0],
      ],
      curves.normalizeHandles([]),
      [40, 40, 40],
    );

    expect(geometry.center).toHaveLength(3);
    for (const point of [...geometry.left, ...geometry.right]) {
      expect(Number.isFinite(point[0])).toBe(true);
      expect(Number.isFinite(point[1])).toBe(true);
      expect(Math.hypot(point[0], point[1])).toBeLessThan(1000);
    }
  });

  it('clamps the inner edge to the bend radius, so the ribbon cannot fold', () => {
    const geometry = service.geometry(
      [
        [0, 0],
        [40, 0],
        [0, 20],
      ],
      curves.normalizeHandles([]),
      [200, 200, 200],
    );

    // Полуширина 100 больше радиуса поворота: без предела внутренний край
    // ушёл бы за центр кривизны и сложился петлёй.
    const center = geometry.center[1];
    const left = geometry.left[1];
    const offset = Math.hypot(left[0] - center[0], left[1] - center[1]);
    expect(offset).toBeLessThan(100);
    expect(Number.isFinite(offset)).toBe(true);
  });

  it('reaches the bend limit softly, without a kink in the inner edge', () => {
    // Дуга окружности радиусом 100: предел — 0.82 R, то есть 82.
    const radius = 100;
    const width = radius * 0.82 * 2;
    const points: ScenePoint[] = [];
    const widths: number[] = [];
    const steps = 40;
    for (let index = 0; index <= steps; index += 1) {
      const angle = (Math.PI / 2) * (index / steps);
      points.push([radius * Math.cos(angle), radius * Math.sin(angle)]);
      widths.push(width);
    }

    const geometry = service.geometry(points, curves.normalizeHandles([]), widths);
    const middle = Math.floor(geometry.center.length / 2);
    const center = geometry.center[middle];
    const left = geometry.left[middle];
    const offset = Math.hypot(left[0] - center[0], left[1] - center[1]);

    // Жёсткий min встал бы ровно в предел и дал излом производной: ширина
    // перестаёт расти рывком, а вместе с ней прыгает масштаб узора воды.
    // Мягкий предел заходит под ограничение плавно.
    expect(offset).toBeLessThan(radius * 0.82);
    expect(offset).toBeGreaterThan(radius * 0.78);
  });

  it('extends open ends along the axis, not across', () => {
    const geometry = service.geometry(
      [
        [0, 100],
        [300, 100],
      ],
      curves.normalizeHandles([]),
      [40, 40],
      1,
      0,
      80,
      120,
    );

    // Начало уходит назад, конец — вперёд: торец уезжает за край поля.
    expect(geometry.center[0][0]).toBeCloseTo(-80, 6);
    expect(geometry.center[geometry.center.length - 1][0]).toBeCloseTo(420, 6);
    expect(geometry.lengths[0]).toBeCloseTo(-80, 6);
    expect(geometry.lengths[geometry.lengths.length - 1]).toBeCloseTo(420, 6);
    // Ширина концов та же: продление не раздувает русло.
    expect(geometry.left[0][1]).toBeCloseTo(120, 6);
    expect(geometry.right[0][1]).toBeCloseTo(80, 6);
  });
});
