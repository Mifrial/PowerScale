import { describe, expect, it } from 'vitest';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import { SceneGeometryService } from '@/modules/Roleplay/Scene/Service/SceneGeometryService';

const service = new SceneGeometryService();

describe('SceneGeometryService', () => {
  it('computes bounds for every shape type', () => {
    expect(service.bounds({ type: 'rect', x: 10, y: 20, w: 100, h: 50 })).toEqual({
      x: 10,
      y: 20,
      width: 100,
      height: 50,
    });
    expect(service.bounds({ type: 'circle', cx: 50, cy: 60, r: 20 })).toEqual({
      x: 30,
      y: 40,
      width: 40,
      height: 40,
    });
    expect(service.bounds({ type: 'point', x: 5, y: 7 })).toEqual({ x: 5, y: 7, width: 0, height: 0 });
    expect(
      service.bounds({
        type: 'wall',
        points: [
          [0, 0],
          [100, 0],
        ],
        width: 10,
      }),
    ).toEqual({ x: -5, y: -5, width: 110, height: 10 });
  });

  it('hits a rect inside and ignores points outside the tolerance', () => {
    const shape: SceneShape = { type: 'rect', x: 0, y: 0, w: 100, h: 100 };

    expect(service.contains(shape, [50, 50], 0)).toBe(true);
    expect(service.contains(shape, [-5, 50], 0)).toBe(false);
    expect(service.contains(shape, [-5, 50], 8)).toBe(true);
  });

  it('поворачивает прямоугольник вокруг центра', () => {
    const shape: SceneShape = { type: 'rect', x: 0, y: 0, w: 100, h: 20 };

    expect(service.bounds(shape, 90)).toEqual({ x: 40, y: -40, width: 20, height: 100 });
    expect(service.contains(shape, [50, 50], 0, 90)).toBe(true);
    expect(service.contains(shape, [95, 10], 0, 90)).toBe(false);
    expect(service.contains(shape, [50, 50], 0)).toBe(false);
    expect(service.outline(shape, 0, 48, 90)).toHaveLength(4);
  });

  it('скругляет углы прямоугольника с запасом радиуса тела', () => {
    const shape: SceneShape = { type: 'rect', x: 0, y: 0, w: 100, h: 100 };
    const outline = service.outline(shape, 32);

    expect(outline.length).toBeGreaterThan(16);
    // Квадратный угол (-32, -32) не входит в контур: у угла запас — дуга
    // радиуса 32, как в circleTouches и на сервере.
    expect(outline.some((point) => Math.hypot(point[0] + 32, point[1] + 32) < 1)).toBe(false);
    for (const point of outline) {
      const nearestX = Math.min(Math.max(point[0], 0), 100);
      const nearestY = Math.min(Math.max(point[1], 0), 100);
      expect(Math.hypot(point[0] - nearestX, point[1] - nearestY)).toBeCloseTo(32, 5);
    }
  });

  it('hits a circle only within the radius plus tolerance', () => {
    const shape: SceneShape = { type: 'circle', cx: 50, cy: 50, r: 20 };

    expect(service.contains(shape, [50, 50], 0)).toBe(true);
    expect(service.contains(shape, [75, 50], 0)).toBe(false);
    expect(service.contains(shape, [75, 50], 6)).toBe(true);
  });

  it('округляет торец стены с запасом тела, как проверка столкновений', () => {
    const shape: SceneShape = {
      type: 'wall',
      points: [
        [0, 0],
        [0, 100],
      ],
      width: 20,
    };
    const outline = service.outline(shape, 16);

    // Нижний торец стены уходит полукругом на 10 + 16 вниз от последней точки,
    // а не обрывается плоской кромкой на y = 100.
    expect(Math.max(...outline.map((point) => point[1]))).toBeGreaterThan(100 + 10 + 16 - 1);
    expect(Math.min(...outline.map((point) => point[0]))).toBeCloseTo(-26, 0);
  });

  it('отодвигает контур полигона на запас тела', () => {
    const shape: SceneShape = {
      type: 'polygon',
      points: [
        [100, 100],
        [200, 100],
        [200, 200],
        [100, 200],
      ],
    };
    const outline = service.outline(shape, 16);

    expect(Math.max(...outline.map((point) => point[0]))).toBeGreaterThan(200 + 16 - 1);
    expect(Math.min(...outline.map((point) => point[1]))).toBeLessThan(100 - 16 + 1);
  });

  it('hits a wall by its half width plus tolerance', () => {
    const shape: SceneShape = {
      type: 'wall',
      points: [
        [0, 0],
        [100, 0],
      ],
      width: 10,
    };

    expect(service.contains(shape, [50, 4], 0)).toBe(true);
    expect(service.contains(shape, [50, 20], 0)).toBe(false);
    expect(service.contains(shape, [50, 10], 6)).toBe(true);
  });

  it('на границе круга, стены и полигона касание строгое, как на сервере', () => {
    // Ровно на clearance сервер пишет «чисто» (`distance < limit`), поэтому
    // клиент не должен отвергать такую точку: на ней держится разворот
    // в узкой лестнице.
    const circle: SceneShape = { type: 'circle', cx: 50, cy: 50, r: 20 };
    expect(service.circleTouches(circle, [75, 50], 5)).toBe(false);
    expect(service.circleTouches(circle, [74.9, 50], 5)).toBe(true);

    const wall: SceneShape = {
      type: 'wall',
      points: [
        [0, 0],
        [100, 0],
      ],
      width: 10,
    };
    expect(service.circleTouches(wall, [50, 15], 10)).toBe(false);
    expect(service.circleTouches(wall, [50, 14.9], 10)).toBe(true);

    const polygon: SceneShape = {
      type: 'polygon',
      points: [
        [0, 0],
        [100, 0],
        [100, 100],
        [0, 100],
      ],
    };
    expect(service.circleTouches(polygon, [110, 50], 10)).toBe(false);
    expect(service.circleTouches(polygon, [109.9, 50], 10)).toBe(true);
  });

  it('замыкает кольцо при проверке расстояния', () => {
    const ring: ScenePoint[] = [
      [0, 0],
      [100, 0],
      [100, 100],
      [0, 100],
    ];

    // Точка слева от кольца ближе всего к замыкающему ребру (0,100)-(0,0).
    expect(service.distanceToPolyline([-4, 50], ring, true)).toBeCloseTo(4);
    expect(service.distanceToPolyline([-4, 50], ring)).toBeGreaterThan(10);
  });

  it('hits a polygon by interior or contour tolerance', () => {
    const shape: SceneShape = {
      type: 'polygon',
      points: [
        [0, 0],
        [100, 0],
        [100, 100],
        [0, 100],
      ],
    };

    expect(service.contains(shape, [50, 50], 0)).toBe(true);
    expect(service.contains(shape, [120, 50], 0)).toBe(false);
    expect(service.contains(shape, [104, 50], 6)).toBe(true);
  });

  it('accounts for bezier handles in polygon bounds', () => {
    const shape: SceneShape = {
      type: 'polygon',
      points: [
        [0, 0],
        [100, 0],
        [100, 100],
      ],
      handles: [
        { in: [0, 0], out: [40, -60] },
        { in: [-40, -60], out: [0, 0] },
        { in: [0, 0], out: [0, 0] },
      ],
    };

    const bounds = service.bounds(shape);

    expect(bounds.y).toBeLessThan(0);
    expect(bounds.height).toBeGreaterThan(100);
  });

  it('hits a ribbon by its width', () => {
    const shape: SceneShape = {
      type: 'path',
      points: [
        [0, 100],
        [300, 100],
      ],
      widths: [40, 40],
    };

    expect(service.contains(shape, [150, 100], 0)).toBe(true);
    expect(service.contains(shape, [150, 118], 0)).toBe(true);
    expect(service.contains(shape, [150, 130], 0)).toBe(false);
    expect(service.contains(shape, [150, 130], 15)).toBe(true);
  });

  it('accounts for ribbon width in bounds', () => {
    const bounds = service.bounds({
      type: 'path',
      points: [
        [0, 100],
        [300, 100],
      ],
      widths: [40, 40],
    });

    expect(bounds.x).toBeCloseTo(0, 6);
    expect(bounds.y).toBeCloseTo(80, 6);
    expect(bounds.width).toBeCloseTo(300, 6);
    expect(bounds.height).toBeCloseTo(40, 6);
  });

  it('даёт готовой проверке те же попадания, что и прямой contains', () => {
    const polygon: SceneShape = {
      type: 'polygon',
      points: [
        [0, 0],
        [100, 0],
        [100, 100],
        [0, 100],
      ],
    };
    const ribbon: SceneShape = {
      type: 'path',
      points: [
        [0, 100],
        [300, 100],
      ],
      widths: [40, 40],
    };
    const polygonProbe = service.probe(polygon);
    const ribbonProbe = service.probe(ribbon);

    const polygonPoints: ScenePoint[] = [
      [50, 50],
      [104, 50],
      [120, 50],
      [-3, 50],
    ];
    const ribbonPoints: ScenePoint[] = [
      [150, 100],
      [150, 118],
      [150, 130],
      [0, 150],
    ];
    for (const point of polygonPoints) {
      expect(polygonProbe.contains(point, 6)).toBe(service.contains(polygon, point, 6));
    }
    for (const point of ribbonPoints) {
      expect(ribbonProbe.contains(point, 15)).toBe(service.contains(ribbon, point, 15));
    }

    expect(polygonProbe.bounds).toEqual(service.bounds(polygon));
    expect(ribbonProbe.bounds).toEqual(service.bounds(ribbon));
  });

  it('hits a point marker within tolerance', () => {
    const shape: SceneShape = { type: 'point', x: 100, y: 100 };

    expect(service.contains(shape, [103, 104], 5)).toBe(true);
    expect(service.contains(shape, [120, 120], 5)).toBe(false);
  });

  it('returns the center of a shape', () => {
    expect(service.center({ type: 'rect', x: 0, y: 0, w: 200, h: 100 })).toEqual([100, 50]);
  });

  it('offsets a closed contour outward with miter joins', () => {
    const square: ScenePoint[] = [
      [0, 0],
      [100, 0],
      [100, 100],
      [0, 100],
    ];

    expect(service.offsetPolygon(square, 10)).toEqual([
      [-10, -10],
      [110, -10],
      [110, 110],
      [-10, 110],
    ]);

    // The concave corner moves into the notch, not into the shape.
    const lShape: ScenePoint[] = [
      [0, 0],
      [100, 0],
      [100, 40],
      [40, 40],
      [40, 100],
      [0, 100],
    ];
    const offset = service.offsetPolygon(lShape, 10);
    expect(offset).not.toBeNull();
    for (const point of offset ?? []) {
      expect(service.pointInPolygon(point, lShape)).toBe(false);
    }

    expect(
      service.offsetPolygon(
        [
          [0, 0],
          [10, 0],
        ],
        5,
      ),
    ).toBeNull();
    expect(
      service.offsetPolygon(
        [
          [0, 0],
          [50, 0],
          [100, 0],
        ],
        5,
      ),
    ).toBeNull();
    expect(
      service.offsetPolygon(
        [
          [0, 0],
          [100, 0],
          [100, 100],
          [0, 100],
          [0, 0],
        ],
        10,
      ),
    ).toEqual([
      [-10, -10],
      [110, -10],
      [110, 110],
      [-10, 110],
    ]);
  });

  it('opens only the ends of a river that touch the board edge', () => {
    const board = { x: 0, y: 0, width: 2000, height: 2000 };
    const river: SceneShape = {
      type: 'path',
      points: [
        [0, 1000],
        [500, 1000],
      ],
      widths: [40, 40],
    };

    // Начало на левом краю поля — открыто, конец в глубине — закрыт (река в озеро).
    const pads = service.openEndPads(river, board, 64);
    expect(pads[0]).toBeGreaterThan(0);
    expect(pads[1]).toBe(0);

    expect(service.openEndPads(river, null, 64)).toEqual([0, 0]);
    expect(service.openEndPads({ type: 'circle', cx: 500, cy: 500, r: 50 }, board, 64)).toEqual([0, 0]);
  });

  it('resizes a rect from a corner and keeps the opposite corner', () => {
    const resized = service.resizeRect({ x: 100, y: 100, w: 200, h: 100 }, 0, 'se', [400, 300], {
      width: 1000,
      height: 1000,
    });

    expect(resized).toEqual({ x: 100, y: 100, w: 300, h: 200 });
  });

  it('resizes a rotated rect in its own axes', () => {
    const shape = { x: 100, y: 100, w: 200, h: 100 };
    const center: ScenePoint = [200, 150];
    const local: ScenePoint = [350, 150];
    const radians = Math.PI / 2;
    const point: ScenePoint = [
      center[0] + (local[0] - center[0]) * Math.cos(radians) - (local[1] - center[1]) * Math.sin(radians),
      center[1] + (local[0] - center[0]) * Math.sin(radians) + (local[1] - center[1]) * Math.cos(radians),
    ];

    const resized = service.resizeRect(shape, 90, 'e', point, { width: 1000, height: 1000 });

    expect(resized.w).toBe(250);
    expect(resized.h).toBe(100);
  });
});
