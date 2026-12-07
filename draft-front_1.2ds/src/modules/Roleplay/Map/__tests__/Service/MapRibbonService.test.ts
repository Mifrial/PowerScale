import { describe, expect, it } from 'vitest';
import type { MapLine } from '@/modules/Roleplay/Map/Dto/MapLine';
import { MapGeometryService } from '@/modules/Roleplay/Map/Service/MapGeometryService';
import { MapRibbonService } from '@/modules/Roleplay/Map/Service/MapRibbonService';

function line(overrides: Partial<MapLine> = {}): MapLine {
  return {
    id: 1,
    variantId: 1,
    color: '#3f6f8f',
    speed: 400,
    points: [
      [0, 0],
      [100, 0],
      [100, 100],
    ],
    widths: [20, 20, 20],
    handles: [],
    segments: [],
    colorBlend: 16,
    decor: {},
    label: '',
    isPresent: true,
    sortOrder: 0,
    ...overrides,
  };
}

const service = new MapRibbonService(new MapGeometryService());

function flowing(overrides: Partial<MapLine> = {}): MapLine {
  return line({
    decor: {
      flow: {
        enabled: true,
        speed: 40,
        density: 50,
        opacity: 20,
        color: '#ffffff',
        direction: 1,
        seed: 7,
      },
    },
    ...overrides,
  });
}

describe('MapRibbonService', () => {
  it('flattens a polyline and keeps the segment index of every sample', () => {
    const flat = service.flatten(line(), 4);

    expect(flat.points[0]).toEqual([0, 0]);
    expect(flat.points.at(-1)).toEqual([100, 100]);
    expect(flat.segmentIndices[0]).toBe(0);
    expect(flat.segmentIndices.at(-1)).toBe(1);
    expect(flat.totalLength).toBeGreaterThan(190);
  });

  it('keeps unit tangents continuous along a Bezier piece', () => {
    const flat = service.flatten(
      line({
        points: [
          [0, 0],
          [100, 0],
        ],
        widths: [20, 20],
        handles: [
          { in: [0, 0], out: [40, 40] },
          { in: [-40, 40], out: [0, 0] },
        ],
      }),
      16,
    );

    expect(flat.tangents).toHaveLength(flat.points.length);
    for (const tangent of flat.tangents) {
      expect(Math.hypot(tangent[0], tangent[1])).toBeCloseTo(1, 6);
    }

    let maxTurn = 0;
    for (let index = 1; index < flat.tangents.length; index += 1) {
      const previous = flat.tangents[index - 1];
      const current = flat.tangents[index];
      const dot = Math.min(1, Math.max(-1, previous[0] * current[0] + previous[1] * current[1]));
      maxTurn = Math.max(maxTurn, Math.acos(dot));
    }

    // Касательная интерполируется между сэмплами, поэтому на границе сэмплов
    // направление непрерывно; здесь проверяем, что нет переворотов и рывков.
    expect(maxTurn).toBeLessThan(0.35);
  });

  it('merges equal neighbouring colours into one continuous run', () => {
    const flat = service.flatten(line(), 4);
    const runs = service.colorRuns(flat, line());

    expect(runs).toEqual([{ from: 0, to: flat.points.length - 1, color: '#3f6f8f' }]);
  });

  it('splits runs by effective segment colour and cuts a gradient gap', () => {
    const source = line({
      segments: [
        { speed: 400, color: null },
        { speed: 1000, color: '#b7a98a' },
      ],
    });
    const layout = service.layout(source, 8);

    expect(layout.runs).toHaveLength(2);
    expect(layout.transitions).toHaveLength(1);
    expect(layout.runs[0].color).toBe('#3f6f8f');
    expect(layout.runs[1].color).toBe('#b7a98a');
    expect(layout.runs[0].to).toBeLessThan(layout.runs[1].from);
    expect(layout.transitions[0].fromColor).toBe('#3f6f8f');
    expect(layout.transitions[0].toColor).toBe('#b7a98a');
  });

  it('keeps a hard border when colorBlend is zero', () => {
    const layout = service.layout(
      line({
        colorBlend: 0,
        segments: [
          { speed: 400, color: null },
          { speed: 1000, color: '#b7a98a' },
        ],
      }),
      8,
    );

    expect(layout.transitions).toEqual([]);
    expect(layout.runs[0].to).toBe(layout.runs[1].from);
  });

  it('builds continuous ribbon edges with a miter at the bend', () => {
    const flat = service.flatten(line(), 8);
    const edges = service.ribbonEdges(flat.points, flat.widths);

    expect(edges.left).toHaveLength(flat.points.length);
    expect(edges.right).toHaveLength(flat.points.length);
    expect(edges.left.every(([x, y]) => Number.isFinite(x) && Number.isFinite(y))).toBe(true);
    const middle = Math.round((flat.points.length - 1) / 2);
    expect(edges.left[middle][0]).not.toBe(edges.right[middle][0]);
  });

  it('interpolates an edge point between samples', () => {
    const edge: [number, number][] = [
      [0, 0],
      [10, 0],
      [20, 0],
    ];

    expect(service.edgePoint(edge, 0.5)).toEqual([5, 0]);
    expect(service.edgePoint(edge, 1.25)).toEqual([12.5, 0]);
  });

  it('builds an inner depth band between width ratios', () => {
    const flat = service.flatten(line(), 4);
    const full = service.ribbonBand(flat, -1, 1);
    const core = service.ribbonBand(flat, -0.36, 0.36);

    expect(core).toHaveLength(flat.points.length * 2);
    const fullWidth = Math.abs(full[0][1] - full[full.length - 1][1]);
    const coreWidth = Math.abs(core[0][1] - core[core.length - 1][1]);
    expect(coreWidth).toBeLessThan(fullWidth);
    expect(coreWidth).toBeGreaterThan(0);
  });

  it('расширяет полосу наружу на заданный отступ', () => {
    const layout = service.layout(line({ id: 12 }), 8);
    const count = layout.flat.points.length;
    const plain = service.ribbonBand(layout.flat, -1, 1, layout.organic);
    const expanded = service.ribbonBand(layout.flat, -1, 1, layout.organic, 5);
    const center = layout.flat.points[0];

    const plainLeft = Math.hypot(plain[0][0] - center[0], plain[0][1] - center[1]);
    const expandedLeft = Math.hypot(expanded[0][0] - center[0], expanded[0][1] - center[1]);
    const plainRight = Math.hypot(plain[plain.length - 1][0] - center[0], plain[plain.length - 1][1] - center[1]);
    const expandedRight = Math.hypot(
      expanded[expanded.length - 1][0] - center[0],
      expanded[expanded.length - 1][1] - center[1],
    );

    expect(expanded).toHaveLength(count * 2);
    expect(expandedLeft - plainLeft).toBeCloseTo(5, 9);
    expect(expandedRight - plainRight).toBeCloseTo(5, 9);
  });

  it('darkens a colour without changing its format', () => {
    expect(service.shade('#3f6f8f', 0.12)).toBe('#37627e');
    expect(service.shade('#3f6f8f', 0)).toBe('#3f6f8f');
  });

  it('lays out deterministic ripple particles and reuses the cache', () => {
    const source = flowing();
    const layout = service.layout(source, 8);
    const particles = service.flowParticles(source, layout);
    const again = service.flowParticles(source, layout);

    expect(particles.length).toBeGreaterThan(0);
    expect(again).toBe(particles);
    expect(new Set(particles.map((particle) => particle.color)).size).toBeGreaterThan(1);
    expect(particles.every((particle) => particle.color !== '#ffffff')).toBe(true);
  });

  it('builds a curved band with a halo for every glint', () => {
    const source = flowing();
    const layout = service.layout(source, 8);
    const particles = service.flowParticles(source, layout);
    const glints = service.flowGlints(particles, layout.flat, 1000, 40, 1);

    expect(glints.length).toBeGreaterThan(0);
    for (const glint of glints) {
      expect(glint.points).toHaveLength(14);
      expect(glint.halo).toHaveLength(14);
      expect(glint.points.every(([x, y]) => Number.isFinite(x) && Number.isFinite(y))).toBe(true);
      expect(glint.alpha).toBeGreaterThan(0);
    }
  });

  it('fades glints out near the ends of the channel', () => {
    const source = flowing();
    const flat = service.layout(source, 8).flat;
    const base = {
      lateral: 0,
      length: 30,
      thickness: 2,
      color: '#ffffff',
      alpha: 1,
      pulse: 0,
      pulsePhase: 0.5,
      speedScale: 1,
    };
    const nearStart = service.flowGlints([{ ...base, phase: 0.01 }], flat, 0, 0, 1);
    const middle = service.flowGlints([{ ...base, phase: 0.5 }], flat, 0, 0, 1);

    expect(middle).toHaveLength(1);
    expect(nearStart.length === 0 || nearStart[0].alpha < middle[0].alpha * 0.6).toBe(true);
  });

  it('moves glints over time and freezes them under reduced motion', () => {
    const source = flowing();
    const layout = service.layout(source, 8);
    const particles = service.flowParticles(source, layout);
    const first = service.flowGlints(particles, layout.flat, 1000, 40, 1);
    const again = service.flowGlints(particles, layout.flat, 1000, 40, 1);
    const later = service.flowGlints(particles, layout.flat, 3000, 40, 1);
    const atZero = service.flowGlints(particles, layout.flat, 0, 40, 1);
    const still = service.flowGlints(particles, layout.flat, 1000, 40, 1, true);

    expect(first.length).toBeGreaterThan(0);
    expect(again).toEqual(first);
    expect(later).not.toEqual(first);
    expect(still).toEqual(atZero);
  });

  it('fades each glint in and out while the position stays put', () => {
    const source = flowing();
    const layout = service.layout(source, 8);
    const particles = service.flowParticles(source, layout);
    const frames = [0, 700, 1400, 2100].map((time) =>
      service.flowGlints(particles, layout.flat, time, 0, 1).map((glint) => glint.alpha),
    );
    const flat = frames.flat();
    const sums = frames.map((frame) => Number(frame.reduce((sum, alpha) => sum + alpha, 0).toFixed(6)));

    expect(flat.length).toBeGreaterThan(0);
    expect(Math.min(...flat)).toBeLessThan(Math.max(...flat));
    expect(new Set(sums).size).toBeGreaterThan(1);
  });

  it('adds more particles as density grows', () => {
    const make = (density: number) =>
      line({
        decor: {
          flow: {
            enabled: true,
            speed: 40,
            density,
            opacity: 20,
            color: '#ffffff',
            direction: 1,
            seed: 7,
          },
        },
      });
    const sparse = service.layout(make(0), 8);
    const dense = service.layout(make(100), 8);

    expect(service.flowParticles(make(100), dense).length).toBeGreaterThan(
      service.flowParticles(make(0), sparse).length,
    );
  });

  it('draws no flow when the decor is disabled', () => {
    const source = line();
    const layout = service.layout(source, 8);

    expect(service.flowParticles(source, layout)).toEqual([]);
    expect(service.flowGlints([], layout.flat, 0, 40, 1)).toEqual([]);
  });

  it('гуляет шириной по длине и оставляет концы русла на геометрии', () => {
    const layout = service.layout(line({ id: 9 }), 16);
    const last = layout.flat.points.length - 1;
    const baseMid = Math.hypot(
      layout.edges.left[0][0] - layout.edges.right[0][0],
      layout.edges.left[0][1] - layout.edges.right[0][1],
    );
    const liveMid = Math.hypot(
      layout.organic.edges.left[0][0] - layout.organic.edges.right[0][0],
      layout.organic.edges.left[0][1] - layout.organic.edges.right[0][1],
    );

    expect(liveMid).toBeCloseTo(baseMid, 6);
    expect(layout.organic.edges.left[last]).toEqual(layout.edges.left[last]);
    expect(layout.organic.edges.right[last]).toEqual(layout.edges.right[last]);

    const deviations = layout.organic.left.map((scale, index) => Math.abs(scale - layout.organic.right[index]));
    expect(Math.max(...deviations)).toBeGreaterThan(0.01);
    for (const scale of [...layout.organic.left, ...layout.organic.right]) {
      expect(scale).toBeGreaterThanOrEqual(0.64);
      expect(scale).toBeLessThanOrEqual(1.36);
    }
  });

  it('строит живую кромку детерминированно, но по-разному для разных лент', () => {
    const first = service.layout(line({ id: 5 }), 8).organic;
    const second = new MapRibbonService(new MapGeometryService()).layout(line({ id: 5 }), 8).organic;
    const other = service.layout(line({ id: 6 }), 8).organic;

    expect(second).toEqual(first);
    expect(other).not.toEqual(first);
  });

  it('следит за живой шириной в полосах глубины и берега', () => {
    const layout = service.layout(line({ id: 12 }), 8);
    const exact = service.ribbonBand(layout.flat, -0.5, 0.5);
    const live = service.ribbonBand(layout.flat, -0.5, 0.5, layout.organic);

    expect(live).toHaveLength(exact.length);
    expect(live).not.toEqual(exact);
    for (const point of live) {
      expect(Number.isFinite(point[0]) && Number.isFinite(point[1])).toBe(true);
    }
  });

  it('полоса при доле ±1 совпадает с живой кромкой заливки', () => {
    const layout = service.layout(line({ id: 12 }), 8);
    const count = layout.flat.points.length;
    const left = service.ribbonBand(layout.flat, 1, 0, layout.organic).slice(0, count);
    const right = service.ribbonBand(layout.flat, -1, 0, layout.organic).slice(0, count);

    left.forEach((point, index) => {
      expect(point[0]).toBeCloseTo(layout.organic.edges.left[index][0], 9);
      expect(point[1]).toBeCloseTo(layout.organic.edges.left[index][1], 9);
    });
    right.forEach((point, index) => {
      expect(point[0]).toBeCloseTo(layout.organic.edges.right[index][0], 9);
      expect(point[1]).toBeCloseTo(layout.organic.edges.right[index][1], 9);
    });
  });

  it('ступень профиля у кромки отстоит от неё ровно на свою долю', () => {
    const layout = service.layout(line({ id: 12 }), 8);
    const count = layout.flat.points.length;
    const band = service.ribbonBand(layout.flat, 0.98, 0, layout.organic).slice(0, count);

    band.forEach((point, index) => {
      const center = layout.flat.points[index];
      const edge = layout.organic.edges.left[index];

      expect(point[0]).toBeCloseTo(center[0] + (edge[0] - center[0]) * 0.98, 9);
      expect(point[1]).toBeCloseTo(center[1] + (edge[1] - center[1]) * 0.98, 9);
    });
  });

  it('отличает воду от дороги по декору и проходимости', () => {
    expect(service.isWater(line({ speed: 400 }))).toBe(true);
    expect(service.isWater(line({ speed: 7000 }))).toBe(false);
    expect(service.isWater(line({ speed: 7000, decor: { water: true } }))).toBe(true);
    expect(service.isWater(line({ speed: 400, decor: { water: false } }))).toBe(false);
  });
});
