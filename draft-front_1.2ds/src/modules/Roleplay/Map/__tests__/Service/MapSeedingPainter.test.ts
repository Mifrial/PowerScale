import { describe, expect, it, vi } from 'vitest';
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
  };
}

function point(overrides: Partial<MapSeedPoint> = {}): MapSeedPoint {
  return { x: 10, y: 20, code: 'tree.broadleaf-01', size: 1, angle: 0, edge: true, ...overrides };
}

describe('MapSeedingPainter', () => {
  it('сажает видимое основание в точку и тень ставит под ствол', () => {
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

    expect(context.drawImage).toHaveBeenCalledWith(image, -25, -90, 50, 100);
    expect(context.ellipse).toHaveBeenCalledWith(0, 0, 17, 4.5, 0, 0, Math.PI * 2);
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

    expect(context.ellipse).toHaveBeenCalledWith(-12.5, 0, 17, 4.5, 0, 0, Math.PI * 2);
  });

  it('внутри массива тень не рисует', () => {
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

    expect(context.ellipse).not.toHaveBeenCalled();
    expect(context.drawImage).toHaveBeenCalled();
  });
});
