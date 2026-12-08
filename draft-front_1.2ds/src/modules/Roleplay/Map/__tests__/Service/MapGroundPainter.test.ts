import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSeedPoint } from '@/modules/Roleplay/Map/Service/MapDecorService';
import { MapGeometryService } from '@/modules/Roleplay/Map/Service/MapGeometryService';
import { MapGroundPainter } from '@/modules/Roleplay/Map/Service/MapGroundPainter';

const geometry = new MapGeometryService();
const square: MapPoint[] = [
  [0, 0],
  [100, 0],
  [100, 100],
  [0, 100],
];

function seed(overrides: Partial<MapSeedPoint> = {}): MapSeedPoint {
  return { x: 50, y: 50, code: 'tree.broadleaf-01', size: 1, edge: false, ...overrides };
}

function painter(): MapGroundPainter {
  return new MapGroundPainter(geometry);
}

let originalGetContext: typeof HTMLCanvasElement.prototype.getContext;

beforeAll(() => {
  // jsdom не умеет canvas: диски и маска собираются в offscreen-спрайты.
  originalGetContext = HTMLCanvasElement.prototype.getContext;
  Object.defineProperty(HTMLCanvasElement.prototype, 'getContext', {
    configurable: true,
    writable: true,
    value: () => ({
      createRadialGradient: () => ({ addColorStop: vi.fn() }),
      fillRect: vi.fn(),
      setTransform: vi.fn(),
      drawImage: vi.fn(),
      beginPath: vi.fn(),
      moveTo: vi.fn(),
      lineTo: vi.fn(),
      closePath: vi.fn(),
      arc: vi.fn(),
      fill: vi.fn(),
      createPattern: () => ({}),
      createImageData: (width: number, height: number) => ({
        data: new Uint8ClampedArray(width * height * 4),
        width,
        height,
      }),
      putImageData: vi.fn(),
      fillStyle: '',
      globalAlpha: 1,
    }),
  });
});

afterAll(() => {
  Object.defineProperty(HTMLCanvasElement.prototype, 'getContext', {
    configurable: true,
    writable: true,
    value: originalGetContext,
  });
});

/** Холст-заглушка: jsdom не умеет canvas, поэтому считаем вызовы. */
function contextStub() {
  return {
    save: vi.fn(),
    restore: vi.fn(),
    clip: vi.fn(),
    clearRect: vi.fn(),
    drawImage: vi.fn(),
    fill: vi.fn(),
    stroke: vi.fn(),
    createPattern: () => ({}),
    createImageData: (width: number, height: number) => ({
      data: new Uint8ClampedArray(width * height * 4),
      width,
      height,
    }),
    putImageData: vi.fn(),
    globalAlpha: 1,
    fillStyle: '',
  };
}

describe('MapGroundPainter', () => {
  it('раскладывает пятна по площади: крупные, средние и подстилка', () => {
    const blobs = painter().layoutOf({ areaId: 1, polygon: square, seed: 0, profile: 'canopy' });

    // 1 га мира = 7 крупных + 8 средних + 2 подстилки; сетка может недобрать
    // крайние ячейки, но порядок величины сохраняется.
    expect(blobs.length).toBeGreaterThanOrEqual(12);
    expect(blobs.length).toBeLessThanOrEqual(17);
    expect(new Set(blobs.map((blob) => blob.tone))).toContain(0);
    expect(new Set(blobs.map((blob) => blob.tone))).toContain(2);
  });

  it('одно зерно повторяет раскладку, другое даёт новую', () => {
    const first = painter().layoutOf({ areaId: 1, polygon: square, seed: 0, profile: 'canopy' });
    const second = painter().layoutOf({ areaId: 1, polygon: square, seed: 0, profile: 'canopy' });
    const other = painter().layoutOf({ areaId: 1, polygon: square, seed: 77, profile: 'canopy' });

    expect(second).toEqual(first);
    expect(other).not.toEqual(first);
  });

  it('не выносит пятна за контур области', () => {
    const blobs = painter().layoutOf({ areaId: 1, polygon: square, seed: 0, profile: 'canopy' });

    for (const blob of blobs) {
      expect(blob.x).toBeGreaterThanOrEqual(0);
      expect(blob.x).toBeLessThanOrEqual(100);
      expect(blob.y).toBeGreaterThanOrEqual(0);
      expect(blob.y).toBeLessThanOrEqual(100);
      expect(geometry.pointInPolygon([blob.x, blob.y], square)).toBe(true);
    }
  });

  it('гигантский полигон прореживается до предела, а не съедает кадр', () => {
    const huge: MapPoint[] = [
      [0, 0],
      [2000, 0],
      [2000, 2000],
      [0, 2000],
    ];
    const blobs = painter().layoutOf({ areaId: 1, polygon: huge, seed: 0, profile: 'canopy' });

    expect(blobs.length).toBeLessThanOrEqual(1400);
    expect(blobs.length).toBeGreaterThan(1000);
  });

  it('рисует землю внутри контура, не обводя его полосой', () => {
    const context = contextStub();
    const path = { addPath: vi.fn() } as unknown as Path2D;

    painter().paint(context as unknown as CanvasRenderingContext2D, {
      areaId: 1,
      polygon: square,
      path,
      baseColor: '#24512f',
      profile: 'canopy',
      points: [seed()],
      seed: 0,
      sizeOf: () => 30,
      pixelScale: 1,
      revision: 1,
    });

    expect(context.clip).toHaveBeenCalledWith(path);
    expect(context.clearRect).toHaveBeenCalled();
    expect(context.stroke).not.toHaveBeenCalled();
    // Пятна плюс маска плотности крон.
    expect(context.drawImage.mock.calls.length).toBeGreaterThan(10);
  });

  it('стелет землю под корнем, вышедшим за контур, до клипа', () => {
    const context = contextStub();
    const path = { addPath: vi.fn() } as unknown as Path2D;

    painter().paint(context as unknown as CanvasRenderingContext2D, {
      areaId: 1,
      polygon: square,
      path,
      baseColor: '#24512f',
      profile: 'canopy',
      points: [seed(), seed({ x: 150, y: 50 })],
      seed: 0,
      sizeOf: () => 30,
      pixelScale: 1,
      revision: 1,
    });

    // Первый рисунок — корень за контуром: он не должен попасть под клип.
    expect(context.drawImage.mock.invocationCallOrder[0]).toBeLessThan(context.clip.mock.invocationCallOrder[0] ?? 0);
  });

  it('у луга пятна крупные и редкие: мелкая рябь на нём читается как грязь', () => {
    const blobs = painter().layoutOf({ areaId: 1, polygon: square, seed: 0, profile: 'turf' });

    expect(blobs.length).toBeGreaterThan(0);
    expect(blobs.length).toBeLessThanOrEqual(5);
    expect(new Set(blobs.map((blob) => blob.tone))).not.toContain(2);
    for (const blob of blobs) expect(blob.radius).toBeGreaterThanOrEqual(36);
  });

  it('луг не стелет корни и маску крон: подложка не зависит от засева', () => {
    const context = contextStub();
    const path = { addPath: vi.fn() } as unknown as Path2D;

    painter().paint(context as unknown as CanvasRenderingContext2D, {
      areaId: 1,
      polygon: square,
      path,
      baseColor: '#6f9b52',
      profile: 'turf',
      points: [seed()],
      seed: 0,
      sizeOf: () => 30,
      pixelScale: 1,
      revision: 1,
    });

    // Только пятна: маска крон и корни — принадлежность лесного профиля.
    expect(context.drawImage.mock.calls.length).toBeLessThan(10);
  });

  it('профиль входит в ключ кэша: луг и лес не делят раскладку', () => {
    const service = painter();
    const canopy = service.layoutOf({ areaId: 1, polygon: square, seed: 0, profile: 'canopy' });
    const turf = service.layoutOf({ areaId: 1, polygon: square, seed: 0, profile: 'turf' });

    expect(turf).not.toEqual(canopy);
  });

  it('смешивает кромку клочьями по обе стороны, не трогая полигон', () => {
    const polygon = square.map((point) => [...point] as MapPoint);
    const blobs = painter().seamOf({ areaId: 7, polygon, profile: 'turf', seed: 0 });

    expect(blobs.length).toBeGreaterThan(30);
    // Языки обеих земель: часть пятен уходит наружу, часть — внутрь области.
    expect(blobs.some((blob) => blob.x < 0 || blob.y < 0)).toBe(true);
    expect(blobs.some((blob) => blob.x > 100 || blob.y > 100)).toBe(true);
    // Геометрия остаётся исходной: смещение живёт только у пятен.
    expect(polygon).toStrictEqual(square);
  });

  it('крошка детерминирована и кэшируется по области, зерну и полигону', () => {
    const service = painter();
    const options = { areaId: 7, polygon: square, profile: 'turf' as const, seed: 0 };

    expect(service.seamOf(options)).toBe(service.seamOf(options));
    expect(service.seamOf({ ...options, seed: 5 })).not.toEqual(service.seamOf(options));
    const shifted = square.map(([x, y]) => [x + 100, y] as MapPoint);
    expect(service.seamOf({ ...options, polygon: shifted })).not.toEqual(service.seamOf(options));
  });

  it('короткий контур не размазывает: у маленькой области кромки нет', () => {
    const tiny: MapPoint[] = [
      [0, 0],
      [10, 0],
      [10, 10],
    ];
    expect(painter().seamOf({ areaId: 3, polygon: tiny, profile: 'turf', seed: 0 })).toEqual([]);
  });

  it('крошка плотная: ядро без полупрозрачной бахромы', () => {
    const blobs = painter().seamOf({ areaId: 7, polygon: square, profile: 'turf', seed: 0 });

    expect(blobs.length).toBeGreaterThan(0);
    for (const blob of blobs) expect(blob.alpha).toBe(1);
  });

  it('рисует клочья кромки отдельным проходом после грунта', () => {
    const context = contextStub();
    const path = { addPath: vi.fn() } as unknown as Path2D;
    painter().paintSeam(context as unknown as CanvasRenderingContext2D, {
      areaId: 1,
      polygon: square,
      path,
      baseColor: '#6f9b52',
      profile: 'turf',
      points: [],
      seed: 0,
      sizeOf: () => 20,
      pixelScale: 1,
      revision: 1,
    });

    expect(context.drawImage).toHaveBeenCalled();
    // Клип к контуру остаётся у грунта: пятна кромки рисуются и снаружи.
    expect(context.clip).not.toHaveBeenCalled();
  });

  it('крошка идёт по выеденному контуру, а без него — по самому полигону', () => {
    const options = {
      areaId: 1,
      polygon: square,
      path: { addPath: vi.fn() } as unknown as Path2D,
      baseColor: '#6f9b52',
      profile: 'turf' as const,
      points: [],
      seed: 0,
      sizeOf: () => 20,
      pixelScale: 1,
      revision: 1,
    };
    const plain = painter();
    expect(plain.seamOf(options).length).toBeGreaterThan(20);

    // Точки выеденного контура сдвинуты: крошка должна лечь по ним, а не по
    // исходному квадрату.
    const bitten = square.map((point) => [point[0] + 6, point[1] + 6] as MapPoint);
    const pulled = plain.seamOf({
      ...options,
      edge: {
        points: bitten,
        samples: bitten.map((point) => ({ point, normal: [0, 1] as MapPoint, progress: 0 })),
        amplitude: 6,
        path: { addPath: vi.fn() } as unknown as Path2D,
      },
    });
    expect(pulled).not.toEqual(plain.seamOf(options));
    const inside = pulled.filter((blob) => blob.x > 4 && blob.x < 108 && blob.y > 4 && blob.y < 108);
    expect(inside.length).toBeGreaterThan(0);
  });
});
