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
});
