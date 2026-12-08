import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import { MAP_TERRAIN_SEAM } from '@/modules/Roleplay/Map/Constant/Map/MAP_TERRAIN_SEAM';
import { MapAreaEdgeService } from '@/modules/Roleplay/Map/Service/MapAreaEdge';

/** jsdom не знает Path2D: контур собирается в заглушку. */
class Path2DStub {
  moveTo = vi.fn();
  lineTo = vi.fn();
  closePath = vi.fn();
}

let originalPath2D: typeof Path2D | undefined;

beforeAll(() => {
  originalPath2D = globalThis.Path2D;
  vi.stubGlobal('Path2D', Path2DStub);
});

afterAll(() => {
  if (originalPath2D === undefined) vi.unstubAllGlobals();
  else vi.stubGlobal('Path2D', originalPath2D);
});

const square: MapPoint[] = [
  [0, 0],
  [200, 0],
  [200, 200],
  [0, 200],
];

function edgeOf(
  service: MapAreaEdgeService,
  areaId = 5,
  polygon = square,
  profile: 'canopy' | 'turf' | 'dry' = 'turf',
) {
  return service.edgeOf(areaId, polygon, profile);
}

describe('MapAreaEdgeService', () => {
  it('строит выеденный контур и кэширует его', () => {
    const service = new MapAreaEdgeService();
    const edge = edgeOf(service);

    expect(edge.points.length).toBeGreaterThan(8);
    expect(edge.samples.length).toBeGreaterThan(8);
    expect(edge.amplitude).toBe(MAP_TERRAIN_SEAM.edges.turf.amplitude);
    expect(edge.path).toBeInstanceOf(Path2DStub);
    expect(service.edgeOf(5, square, 'turf')).toBe(edge);
  });

  it('не выводит бугры за предел и не оставляет ровной линии', () => {
    const edge = edgeOf(new MapAreaEdgeService());
    const limit = MAP_TERRAIN_SEAM.edges.turf.amplitude * 1.2;
    let deviated = 0;
    for (const [x, y] of edge.points) {
      // Квадрат 200×200: отклонение по каждой оси не выходит за предел.
      expect(Math.min(Math.abs(x), Math.abs(y), Math.abs(x - 200), Math.abs(y - 200))).toBeLessThanOrEqual(
        limit + 1e-6,
      );
      if (x < -0.5 || y < -0.5 || x > 200.5 || y > 200.5) deviated += 1;
    }
    // Край выеден в обе стороны, а не сдвинут целиком.
    expect(deviated).toBeGreaterThan(0);
  });

  it('кромка округлая: без игл и отвесных ступеней', () => {
    const edge = edgeOf(new MapAreaEdgeService());
    const points = edge.points;
    const count = points.length;

    // Игла торчит над хордой соседей: у округлого края стрелка прогиба мала.
    for (let index = 0; index < count; index += 1) {
      const before = points[(index - 1 + count) % count];
      const after = points[(index + 1) % count];
      const point = points[index];
      const dx = after[0] - before[0];
      const dy = after[1] - before[1];
      const length = Math.hypot(dx, dy) || 1;
      const sagitta = Math.abs((point[0] - before[0]) * dy - (point[1] - before[1]) * dx) / length;
      expect(sagitta).toBeLessThan(MAP_TERRAIN_SEAM.edges.turf.amplitude * 0.4);
    }
  });

  it('профиль и зерно области меняют рисунок кромки', () => {
    const service = new MapAreaEdgeService();
    expect(edgeOf(service, 5, square, 'canopy').points).not.toEqual(edgeOf(service, 5, square, 'turf').points);
    expect(edgeOf(service, 6, square, 'turf').points).not.toEqual(edgeOf(service, 5, square, 'turf').points);
  });

  it('короткий контур возвращает сам полигон', () => {
    const tiny: MapPoint[] = [
      [0, 0],
      [10, 0],
      [10, 10],
    ];
    const edge = edgeOf(new MapAreaEdgeService(), 1, tiny);
    expect(edge.points).toBe(tiny);
    expect(edge.amplitude).toBe(0);
  });
});
