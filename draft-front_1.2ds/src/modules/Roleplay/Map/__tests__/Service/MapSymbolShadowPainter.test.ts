import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import type { MapPoint } from '@/modules/Roleplay/Map/Dto/MapPoint';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import { MapSymbolShadowPainter } from '@/modules/Roleplay/Map/Service/MapSymbolShadowPainter';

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

describe('MapSymbolShadowPainter', () => {
  let originalGetContext: typeof HTMLCanvasElement.prototype.getContext;
  let originalPath2D: typeof Path2D | undefined;
  let contexts = 0;

  beforeAll(() => {
    originalGetContext = HTMLCanvasElement.prototype.getContext;
    Object.defineProperty(HTMLCanvasElement.prototype, 'getContext', {
      configurable: true,
      writable: true,
      value: () => {
        contexts += 1;

        return {
          scale: vi.fn(),
          translate: vi.fn(),
          rotate: vi.fn(),
          save: vi.fn(),
          restore: vi.fn(),
          fill: vi.fn(),
          stroke: vi.fn(),
          drawImage: vi.fn(),
          fillStyle: '',
          strokeStyle: '',
          lineWidth: 1,
          lineJoin: 'miter',
          globalAlpha: 1,
        };
      },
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

  it('берёт нарисованный контур тени и не рисует без него', () => {
    const painter = new MapSymbolShadowPainter();
    const contour: MapPoint[] = [
      [-40, -20],
      [40, -20],
      [60, 30],
      [0, 50],
      [-60, 30],
    ];

    expect(painter.contourOf(symbol({ shadowFootprint: contour }))).toBe(contour);
    expect(painter.contourOf(symbol())).toEqual([]);
  });

  it('разворачивает ручки контура тени в гладкий полигон', () => {
    const painter = new MapSymbolShadowPainter();
    const contour: MapPoint[] = [
      [-10, 0],
      [10, 0],
      [0, 10],
    ];

    const shadow = painter.contourOf(
      symbol({
        shadowFootprint: contour,
        shadowHandles: [
          { in: [0, 0], out: [0, 6] },
          { in: [0, 0], out: [0, 6] },
          { in: [0, 0], out: [0, 6] },
        ],
      }),
    );

    expect(shadow).not.toBe(contour);
    expect(shadow.length).toBeGreaterThan(contour.length);
  });

  it('собирает патч один раз и рисует его по контуру', () => {
    contexts = 0;
    const painter = new MapSymbolShadowPainter();
    const drawImage = vi.fn();
    const context = {
      save: vi.fn(),
      restore: vi.fn(),
      translate: vi.fn(),
      rotate: vi.fn(),
      scale: vi.fn(),
      drawImage,
    } as unknown as CanvasRenderingContext2D;
    const contour: MapPoint[] = [
      [-80, -60],
      [80, -60],
      [90, 0],
      [0, 20],
      [-90, 0],
    ];
    const city = symbol({ shadowFootprint: contour });

    painter.paint(context, city, contour, 2);
    painter.paint(context, city, contour, 2);

    expect(drawImage).toHaveBeenCalledTimes(2);
    expect(contexts).toBe(1);
  });

  it('не рисует тень по слишком короткому контуру', () => {
    const painter = new MapSymbolShadowPainter();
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
