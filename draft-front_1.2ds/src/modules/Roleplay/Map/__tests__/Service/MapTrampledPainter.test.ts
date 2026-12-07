import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { MapDirtTexture } from '@/modules/Roleplay/Map/Service/MapDirtTexture';
import { MapTrampledPainter } from '@/modules/Roleplay/Map/Service/MapTrampledPainter';

function symbol(overrides: Partial<MapSymbol> = {}): MapSymbol {
  return {
    id: 1,
    assetId: 7,
    assetPublicId: null,
    assetMeta: { code: 'settle.city-01', kind: 'settlement', size: 180 },
    x: 100,
    y: 100,
    scale: 100,
    rotation: 0,
    mirror: 'none',
    sortOrder: 0,
    ...overrides,
  };
}

describe('MapTrampledPainter', () => {
  let originalGetContext: typeof HTMLCanvasElement.prototype.getContext;
  let originalPath2D: typeof Path2D | undefined;

  beforeAll(() => {
    originalGetContext = HTMLCanvasElement.prototype.getContext;
    Object.defineProperty(HTMLCanvasElement.prototype, 'getContext', {
      configurable: true,
      writable: true,
      value: () => ({
        scale: vi.fn(),
        translate: vi.fn(),
        rotate: vi.fn(),
        save: vi.fn(),
        restore: vi.fn(),
        clip: vi.fn(),
        fill: vi.fn(),
        drawImage: vi.fn(),
        fillStyle: '',
        globalAlpha: 1,
      }),
    });
    originalPath2D = globalThis.Path2D;
    class FakePath2D {
      moveTo(): void {}

      lineTo(): void {}

      closePath(): void {}
    }
    Object.defineProperty(globalThis, 'Path2D', {
      configurable: true,
      writable: true,
      value: FakePath2D,
    });
  });

  afterAll(() => {
    Object.defineProperty(HTMLCanvasElement.prototype, 'getContext', {
      configurable: true,
      writable: true,
      value: originalGetContext,
    });
    if (originalPath2D === undefined) {
      Reflect.deleteProperty(globalThis, 'Path2D');
    } else {
      Object.defineProperty(globalThis, 'Path2D', {
        configurable: true,
        writable: true,
        value: originalPath2D,
      });
    }
  });

  it('берёт контур штампа, а без него строит эллипс у основания', () => {
    const painter = new MapTrampledPainter();
    const polygon: MapPoint[] = [
      [-10, -5],
      [10, -5],
      [0, 5],
    ];

    expect(painter.contourOf(symbol({ footprint: polygon }))).toBe(polygon);

    const generated = painter.contourOf(symbol());
    expect(generated.length).toBeGreaterThan(8);
    expect(generated[0][0]).toBeGreaterThan(0);
    expect(generated[0][1]).toBeCloseTo(0, 5);
    for (const [x, y] of generated) {
      expect(Math.abs(x)).toBeLessThanOrEqual(180 * 0.62 + 1e-6);
      expect(Math.abs(y)).toBeLessThanOrEqual(180 * 0.24 + 1e-6);
    }
  });

  it('у земли свой контур, а без него — контур основания', () => {
    const painter = new MapTrampledPainter();
    const footprint: MapPoint[] = [
      [-10, -5],
      [10, -5],
      [0, 5],
    ];
    const trampled: MapPoint[] = [
      [-20, -10],
      [20, -10],
      [0, 12],
    ];

    expect(painter.contourOf(symbol({ footprint, trampledFootprint: trampled }))).toBe(trampled);
    expect(painter.contourOf(symbol({ footprint }))).toBe(footprint);
  });

  it('разворачивает ручки контура в гладкий полигон', () => {
    const painter = new MapTrampledPainter();
    const footprint: MapPoint[] = [
      [-10, 0],
      [10, 0],
      [0, 10],
    ];

    const contour = painter.contourOf(
      symbol({
        footprint,
        footprintHandles: [
          { in: [0, 0], out: [0, 6] },
          { in: [0, 0], out: [0, 6] },
          { in: [0, 0], out: [0, 6] },
        ],
      }),
    );

    expect(contour).not.toBe(footprint);
    expect(contour.length).toBeGreaterThan(footprint.length);
  });

  it('собирает и рисует мягкий патч по контуру', () => {
    const texture = {
      grainPattern: () => null,
      blobSprite: () => null,
    } as unknown as MapDirtTexture;
    const painter = new MapTrampledPainter(texture);
    const drawImage = vi.fn();
    const context = {
      save: vi.fn(),
      restore: vi.fn(),
      translate: vi.fn(),
      rotate: vi.fn(),
      scale: vi.fn(),
      drawImage,
    } as unknown as CanvasRenderingContext2D;
    const polygon: MapPoint[] = [
      [-80, -60],
      [80, -60],
      [90, 0],
      [0, 20],
      [-90, 0],
    ];

    painter.paint(context, symbol({ footprint: polygon }), polygon, 2);

    expect(drawImage).toHaveBeenCalledTimes(1);
  });

  it('не рисует площадку по слишком короткому контуру', () => {
    const painter = new MapTrampledPainter();
    const context = { drawImage: vi.fn() } as unknown as CanvasRenderingContext2D;
    painter.paint(
      context,
      symbol(),
      [
        [0, 0],
        [1, 1],
      ],
      1,
    );

    expect(context.drawImage).not.toHaveBeenCalled();
  });
});
