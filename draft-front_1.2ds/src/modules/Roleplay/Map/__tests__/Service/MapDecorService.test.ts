import { describe, expect, it } from 'vitest';
import type { MapAreaDecor } from '@/modules/Roleplay/Map/Dto/MapAreaDecor';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import { MAP_SCATTER_MAX } from '@/modules/Roleplay/Map/Constant/Map/MAP_SCATTER';
import { MAP_DECOR_MAX_POINTS } from '@/modules/Roleplay/Map/Service/MapDecorService';
import { MapDecorService } from '@/modules/Roleplay/Map/Service/MapDecorService';
import { MapGeometryService } from '@/modules/Roleplay/Map/Service/MapGeometryService';

const geometry = new MapGeometryService();
const service = new MapDecorService(geometry);

const square: MapPoint[] = [
  [0, 0],
  [400, 0],
  [400, 400],
  [0, 400],
];

function decor(overrides: Partial<MapAreaDecor> = {}): MapAreaDecor {
  return {
    set: 'tree',
    density: 25,
    scale: 100,
    jitter: 60,
    seed: 0,
    ...overrides,
  };
}

describe('MapDecorService', () => {
  it('lays out the same points for the same area, seed and settings', () => {
    const first = service.layout(1, square, decor());
    const second = service.layout(1, square, decor());
    const other = new MapDecorService(geometry).layout(1, square, decor());

    expect(second).toEqual(first);
    expect(other).toEqual(first);
    expect(first.length).toBeGreaterThan(100);
  });

  it('changes the layout when the seed changes', () => {
    const first = service.layout(2, square, decor({ seed: 1 }));
    const second = service.layout(2, square, decor({ seed: 2 }));

    expect(second).not.toEqual(first);
  });

  it('keeps every point inside the polygon', () => {
    const points = service.layout(3, square, decor());

    expect(points.length).toBeGreaterThan(20);
    for (const point of points) {
      expect(geometry.pointInPolygon([point.x, point.y], square)).toBe(true);
    }
  });

  it('returns nothing without a set, at zero density or for a degenerate polygon', () => {
    expect(service.layout(4, square, { density: 25 })).toEqual([]);
    expect(service.layout(5, square, decor({ density: 0 }))).toEqual([]);
    expect(
      service.layout(
        6,
        [
          [0, 0],
          [10, 0],
        ],
        decor(),
      ),
    ).toEqual([]);
  });

  it('caps the number of symbols for huge polygons', () => {
    const huge: MapPoint[] = [
      [0, 0],
      [4000, 0],
      [4000, 4000],
      [0, 4000],
    ];
    const points = service.layout(7, huge, decor({ density: 200, jitter: 0 }));

    expect(points.length).toBeLessThanOrEqual(MAP_DECOR_MAX_POINTS);
  });

  it('mixes symbols by their shares in a set', () => {
    const points = service.layout(8, square, decor({ set: 'mixed', density: 30, jitter: 90 }));
    const counts = { grass: 0, tree: 0, pine: 0, field: 0, stump: 0, dead: 0 };
    for (const point of points) {
      counts[point.kind] += 1;
    }

    expect(counts.grass).toBeGreaterThan(counts.tree);
    expect(counts.grass).toBeGreaterThan(counts.pine);
    expect(counts.tree).toBeGreaterThan(10);
    expect(counts.pine).toBeGreaterThan(10);
    expect(counts.field).toBe(0);
  });

  it('uses the set defaults when explicit values are absent', () => {
    const grass = service.layout(9, square, { set: 'grass' });
    const trees = service.layout(9, square, { set: 'tree' });

    expect(grass.length).toBeGreaterThan(trees.length);
  });

  it('clamps out-of-range settings instead of failing', () => {
    const points = service.layout(10, square, decor({ density: 500 }));

    expect(points.length).toBeGreaterThan(0);
    expect(points.length).toBeLessThanOrEqual(MAP_DECOR_MAX_POINTS);
  });
});

describe('MapDecorService.seeding', () => {
  const seeding = {
    sprites: [
      { code: 'tree.broadleaf-01', share: 50 },
      { code: 'tree.broadleaf-02', share: 50 },
    ],
    density: 50,
    scaleMin: 60,
    scaleMax: 115,
    clump: 70,
    jitter: 90,
    seed: 5,
  };

  it('lays out the same points for the same area, seed and settings', () => {
    const first = service.seeding(1, square, seeding);
    const second = new MapDecorService(geometry).seeding(1, square, seeding);

    expect(second).toEqual(first);
  });

  it('gives the requested number of points inside the polygon', () => {
    const points = service.seeding(2, square, seeding);

    expect(points).toHaveLength(800);
    for (const point of points) {
      expect(geometry.pointInPolygon([point.x, point.y], square)).toBe(true);
    }
  });

  it('marks only the edge band and keeps both codes in the mix', () => {
    const points = service.seeding(3, square, seeding);
    const codes = new Set(points.map((point) => point.code));

    expect(codes).toEqual(new Set(['tree.broadleaf-01', 'tree.broadleaf-02']));
    expect(points.some((point) => point.edge)).toBe(true);
    expect(points.some((point) => !point.edge)).toBe(true);
  });

  it('changes the layout when the seed changes', () => {
    const first = service.seeding(4, square, seeding);
    const second = service.seeding(4, square, { ...seeding, seed: 6 });

    expect(second).not.toEqual(first);
  });

  it('draws nothing without a mix', () => {
    expect(service.seeding(5, square, { ...seeding, sprites: [] })).toEqual([]);
  });
});

describe('MapDecorService.scatterAssets', () => {
  const layers = [
    { code: 'tree.cypress-01', share: 0.6 },
    { code: 'tree.olive-01', share: 0.4 },
  ];

  it('lays out the same points for the same area, seed and settings', () => {
    const first = service.scatterAssets(1, [square], layers, { density: 20, jitter: 80, seed: 3 });
    const second = new MapDecorService(geometry).scatterAssets(1, [square], layers, {
      density: 20,
      jitter: 80,
      seed: 3,
    });

    expect(second).toEqual(first);
    expect(first.length).toBeGreaterThan(50);
  });

  it('changes the layout when the seed changes', () => {
    const first = service.scatterAssets(2, [square], layers, { density: 20, jitter: 80, seed: 1 });
    const second = service.scatterAssets(2, [square], layers, { density: 20, jitter: 80, seed: 2 });

    expect(second).not.toEqual(first);
  });

  it('keeps every point inside the union of polygons', () => {
    const second: MapPoint[] = [
      [500, 0],
      [700, 0],
      [700, 200],
      [500, 200],
    ];
    const points = service.scatterAssets(3, [square, second], layers, {
      density: 20,
      jitter: 80,
      seed: 4,
    });

    expect(points.length).toBeGreaterThan(50);
    for (const point of points) {
      const inside =
        geometry.pointInPolygon([point.x, point.y], square) || geometry.pointInPolygon([point.x, point.y], second);
      expect(inside).toBe(true);
    }
  });

  it('mixes asset codes by their shares', () => {
    const points = service.scatterAssets(4, [square], layers, { density: 30, jitter: 90, seed: 5 });
    const cypress = points.filter((point) => point.code === 'tree.cypress-01').length;
    const olive = points.filter((point) => point.code === 'tree.olive-01').length;

    expect(cypress).toBeGreaterThan(olive);
    expect(olive).toBeGreaterThan(10);
  });

  it('keeps scattered stamps at or below the requested size and never mirrors', () => {
    const points = service.scatterAssets(10, [square], layers, { density: 20, jitter: 80, seed: 6 });

    expect(points.length).toBeGreaterThan(50);
    for (const point of points) {
      expect(point.size).toBeGreaterThanOrEqual(0.8);
      expect(point.size).toBeLessThanOrEqual(1);
      expect(point).not.toHaveProperty('mirror');
    }
  });

  it('returns nothing for an empty polygon, zero density or no layers', () => {
    expect(service.scatterAssets(5, [], layers, { density: 20, jitter: 80, seed: 1 })).toEqual([]);
    expect(service.scatterAssets(6, [square], layers, { density: 0, jitter: 80, seed: 1 })).toEqual([]);
    expect(service.scatterAssets(7, [square], [], { density: 20, jitter: 80, seed: 1 })).toEqual([]);
    const degenerate: MapPoint[] = [
      [0, 0],
      [10, 0],
    ];
    expect(service.scatterAssets(8, [degenerate], layers, { density: 20, jitter: 80, seed: 1 })).toEqual([]);
  });

  it('caps the number of stamps for huge polygons', () => {
    const huge: MapPoint[] = [
      [0, 0],
      [4000, 0],
      [4000, 4000],
      [0, 4000],
    ];
    const points = service.scatterAssets(9, [huge], layers, { density: 40, jitter: 0, seed: 1 });

    expect(points.length).toBeLessThanOrEqual(MAP_SCATTER_MAX);
  });
});
