import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import type { MapSeedPoint } from '@/modules/Roleplay/Map/Service/MapDecorService';
import { MapSeedingPainter } from '@/modules/Roleplay/Map/Service/MapSeedingPainter';
import type { IMapSpriteAnchors } from '@/modules/Roleplay/Map/Service/MapSpriteAnchorService';

/** Контекст, который запоминает вызовы рисования. */
function contextRecorder() {
  return {
    save: vi.fn(),
    restore: vi.fn(),
    translate: vi.fn(),
    rotate: vi.fn(),
    beginPath: vi.fn(),
    ellipse: vi.fn(),
    fill: vi.fn(),
    drawImage: vi.fn(),
    fillStyle: '',
    globalAlpha: 1,
  };
}

function point(overrides: Partial<MapSeedPoint> = {}): MapSeedPoint {
  return { x: 10, y: 20, code: 'tree.broadleaf-01', size: 1, edge: true, ...overrides };
}

let originalGetContext: typeof HTMLCanvasElement.prototype.getContext;

beforeAll(() => {
  // jsdom не умеет canvas: мягкая тень собирается в offscreen-спрайт.
  originalGetContext = HTMLCanvasElement.prototype.getContext;
  Object.defineProperty(HTMLCanvasElement.prototype, 'getContext', {
    configurable: true,
    writable: true,
    value: () => ({
      createRadialGradient: () => ({ addColorStop: vi.fn() }),
      fillRect: vi.fn(),
      fillStyle: '',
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

describe('MapSeedingPainter', () => {
  it('сажает видимое основание в точку и мягкую тень ставит под ствол', () => {
    const context = contextRecorder();
    const image = { naturalWidth: 100, naturalHeight: 200 } as HTMLImageElement;
    const anchors: IMapSpriteAnchors = {
      of: () => ({ width: 100, height: 200, bottomInset: 20, baseX: 50 }),
    };
    const painter = new MapSeedingPainter(anchors);

    painter.paint(context as unknown as CanvasRenderingContext2D, {
      points: [point()],
      spriteOf: () => ({ publicId: 'sprite', image, meta: { size: 100 } }),
      onImageLoad: vi.fn(),
    });

    // Тень — спрайт мягкой тени, растянутый под эллипс (радиусы 17 и 5).
    expect(context.drawImage).toHaveBeenNthCalledWith(1, expect.any(HTMLCanvasElement), -6, 15.5, 34, 10);
    expect(context.drawImage).toHaveBeenNthCalledWith(2, image, -15, -70, 50, 100);
  });

  it('сдвигает тень к центру ствола, а не картинки', () => {
    const context = contextRecorder();
    const image = { naturalWidth: 100, naturalHeight: 200 } as HTMLImageElement;
    const anchors: IMapSpriteAnchors = {
      of: () => ({ width: 100, height: 200, bottomInset: 0, baseX: 25 }),
    };
    const painter = new MapSeedingPainter(anchors);

    painter.paint(context as unknown as CanvasRenderingContext2D, {
      points: [point()],
      spriteOf: () => ({ publicId: 'sprite', image, meta: { size: 100 } }),
      onImageLoad: vi.fn(),
    });

    expect(context.drawImage).toHaveBeenNthCalledWith(1, expect.any(HTMLCanvasElement), -18.5, 15.5, 34, 10);
  });

  it('внутри массива отдельной тени нет: глубину дают крон и заливка', () => {
    const context = contextRecorder();
    const painter = new MapSeedingPainter({
      of: () => ({ width: 100, height: 200, bottomInset: 0, baseX: 50 }),
    });

    painter.paint(context as unknown as CanvasRenderingContext2D, {
      points: [point({ edge: false })],
      spriteOf: () => ({
        publicId: 'sprite',
        image: { naturalWidth: 100, naturalHeight: 200 } as HTMLImageElement,
        meta: { size: 100 },
      }),
      onImageLoad: vi.fn(),
    });

    expect(context.drawImage).toHaveBeenCalledTimes(1);
  });

  it('рисует тень у всех деревьев, когда режим all', () => {
    const context = contextRecorder();
    const painter = new MapSeedingPainter({
      of: () => ({ width: 100, height: 200, bottomInset: 0, baseX: 50 }),
    });

    painter.paint(context as unknown as CanvasRenderingContext2D, {
      points: [point({ edge: false })],
      spriteOf: () => ({
        publicId: 'sprite',
        image: { naturalWidth: 100, naturalHeight: 200 } as HTMLImageElement,
        meta: { size: 100 },
      }),
      onImageLoad: vi.fn(),
      shadow: 'all',
    });

    expect(context.drawImage).toHaveBeenCalledTimes(2);
  });

  it('не рисует тени, когда режим none', () => {
    const context = contextRecorder();
    const painter = new MapSeedingPainter({
      of: () => ({ width: 100, height: 200, bottomInset: 0, baseX: 50 }),
    });

    painter.paint(context as unknown as CanvasRenderingContext2D, {
      points: [point()],
      spriteOf: () => ({
        publicId: 'sprite',
        image: { naturalWidth: 100, naturalHeight: 200 } as HTMLImageElement,
        meta: { size: 100 },
      }),
      onImageLoad: vi.fn(),
      shadow: 'none',
    });

    expect(context.drawImage).toHaveBeenCalledTimes(1);
  });

  it('не рисует деревья за видимой частью мира', () => {
    const context = contextRecorder();
    const painter = new MapSeedingPainter({
      of: () => ({ width: 100, height: 200, bottomInset: 0, baseX: 50 }),
    });

    painter.paint(context as unknown as CanvasRenderingContext2D, {
      points: [point()],
      spriteOf: () => ({
        publicId: 'sprite',
        image: { naturalWidth: 100, naturalHeight: 200 } as HTMLImageElement,
        meta: { size: 100 },
      }),
      onImageLoad: vi.fn(),
      visible: { minX: 100, minY: 100, maxX: 200, maxY: 200 },
    });

    expect(context.drawImage).not.toHaveBeenCalled();
  });
});
