import { describe, expect, it, vi } from 'vitest';
import type { MapSymbol } from '@/modules/Roleplay/Map/Dto/MapSymbol';
import type { IMapSpriteAnchors } from '@/modules/Roleplay/Map/Service/MapSpriteAnchorService';
import { MapSymbolPainter } from '@/modules/Roleplay/Map/Service/MapSymbolPainter';

function symbol(overrides: Partial<MapSymbol> = {}): MapSymbol {
  return {
    id: 1,
    assetId: 7,
    assetPublicId: null,
    assetMeta: { code: 'tree.cypress-01', kind: 'tree', size: 200 },
    x: 100,
    y: 100,
    scale: 100,
    rotation: 0,
    mirror: 'none',
    sortOrder: 0,
    ...overrides,
  };
}

describe('MapSymbolPainter', () => {
  it('ловит точку внутри спрайта и не ловит над основанием', () => {
    const painter = new MapSymbolPainter();
    const cypress = symbol();

    expect(painter.hitTest([cypress], [100, 50])?.id).toBe(1);
    expect(painter.hitTest([cypress], [100, 150])).toBeNull();
    expect(painter.hitTest([cypress], [250, 50])).toBeNull();
  });

  it('учитывает поворот вокруг основания', () => {
    const painter = new MapSymbolPainter();
    const rotated = symbol({ rotation: 90 });

    expect(painter.hitTest([rotated], [200, 100])?.id).toBe(1);
    expect(painter.hitTest([rotated], [0, 100])).toBeNull();
  });

  it('возвращает верхний штамп по порядку отрисовки', () => {
    const painter = new MapSymbolPainter();
    const lower = symbol({ id: 1, y: 100 });
    const upper = symbol({ id: 2, y: 110, sortOrder: 1 });

    expect(painter.hitTest([lower, upper], [100, 60])?.id).toBe(2);
  });

  it('ловит непроходимый контур за пределами спрайта', () => {
    const painter = new MapSymbolPainter();
    const rock = symbol({
      assetMeta: { code: 'rock.stone-01', kind: 'rock', size: 100 },
      footprint: [
        [-40, 0],
        [40, 0],
        [0, 60],
      ],
    });

    expect(painter.hitTest([rock], [100, 130])?.id).toBe(1);
    expect(painter.hitTest([rock], [100, 180])).toBeNull();
  });

  it('масштабирует контур вместе со штампом', () => {
    const painter = new MapSymbolPainter();
    const rock = symbol({
      assetMeta: { code: 'rock.stone-01', kind: 'rock', size: 100 },
      scale: 200,
      footprint: [
        [-40, 0],
        [40, 0],
        [0, 60],
      ],
    });

    expect(painter.hitTest([rock], [100, 210])?.id).toBe(1);
  });

  it('строит подножие горы в мире и отдаёт его Y по X', () => {
    const anchors: IMapSpriteAnchors = {
      of: () => ({ width: 10, height: 10, bottomInset: 0, baseX: 5, ground: [0.5, 1] }),
    };
    const painter = new MapSymbolPainter(anchors);
    const publicId = 'mountain-1';
    cacheImage(painter, publicId, fakeImage(10, 10));
    const mountain = symbol({
      assetPublicId: publicId,
      assetMeta: { code: 'mountain.peak-01', kind: 'mountain', size: 100 },
    });

    const line = painter.groundLine(mountain, () => {});

    expect(line).not.toBeNull();
    expect(line?.anchorY).toBe(100);
    expect(line?.points).toEqual([
      [50, 50],
      [150, 100],
    ]);
    expect(painter.groundYAt(line!, 100)).toBeCloseTo(75, 5);
    expect(painter.groundYAt(line!, 40)).toBeNull();
  });

  it('прячет дерево на склоне горы за её телом', () => {
    const anchors: IMapSpriteAnchors = {
      of: () => ({
        width: 10,
        height: 10,
        bottomInset: 0,
        baseX: 5,
        ground: [0.95, 1],
        alpha: new Uint8Array(100).fill(255),
      }),
    };
    const painter = new MapSymbolPainter(anchors);
    const publicId = 'mountain-2';
    cacheImage(painter, publicId, fakeImage(10, 10));
    const mountain = symbol({
      assetPublicId: publicId,
      assetMeta: { code: 'mountain.peak-01', kind: 'mountain', size: 100 },
    });

    const depth = painter.mountainDepth(mountain, () => {});

    // Основание на непрозрачном пикселе: дерево за телом горы, хотя измеренный
    // контур (97.5) прошёл выше точки и считал бы её стоящей перед скалой.
    expect(painter.depthOf([depth!], 100, 99)).toBe(99);
    expect(painter.depthOf([depth!], 100, 50)).toBe(50);
    // X вне подножия — обычный порядок по Y.
    expect(painter.depthOf([depth!], 40, 50)).toBe(50);
  });

  it('скрывает дерево, чьё основание попало в основание горы', () => {
    const anchors: IMapSpriteAnchors = {
      of: () => ({
        width: 10,
        height: 10,
        bottomInset: 0,
        baseX: 5,
        ground: [0.95, 1],
        alpha: new Uint8Array(100).fill(255),
      }),
    };
    const painter = new MapSymbolPainter(anchors);
    const publicId = 'mountain-4';
    cacheImage(painter, publicId, fakeImage(10, 10));
    const mountain = symbol({
      assetPublicId: publicId,
      assetMeta: { code: 'mountain.peak-01', kind: 'mountain', size: 100 },
      footprint: [
        [-40, -40],
        [40, -40],
        [40, 0],
        [-40, 0],
      ],
    });

    const depth = painter.mountainDepth(mountain, () => {});

    // (100, 80) — внутри основания: дерево не рисуется вовсе.
    expect(painter.hiddenAt([depth!], 100, 80)).toBe(true);
    // (100, 20) — выше основания: обычный склон, уходит за тело.
    expect(painter.hiddenAt([depth!], 100, 20)).toBe(false);
    expect(painter.depthOf([depth!], 100, 20)).toBe(20);
  });

  it('рисует дерево из переднего плана поверх горы', () => {
    const anchors: IMapSpriteAnchors = {
      of: () => ({
        width: 10,
        height: 10,
        bottomInset: 0,
        baseX: 5,
        ground: [0.95, 1],
        alpha: new Uint8Array(100).fill(255),
      }),
    };
    const painter = new MapSymbolPainter(anchors);
    const publicId = 'mountain-6';
    cacheImage(painter, publicId, fakeImage(10, 10));
    const mountain = symbol({
      assetPublicId: publicId,
      assetMeta: { code: 'mountain.peak-01', kind: 'mountain', size: 100 },
      front: [
        [-40, -40],
        [40, -40],
        [40, 0],
        [-40, 0],
      ],
    });

    const depth = painter.mountainDepth(mountain, () => {});

    // (100, 80) — в переднем плане на непрозрачном пикселе: всё равно поверх.
    expect(painter.frontAt([depth!], 100, 80)).toBe(true);
    expect(painter.depthOf([depth!], 100, 80)).toBeCloseTo(100.02, 5);
    // (100, 20) — вне переднего плана: обычный склон, уходит за тело.
    expect(painter.frontAt([depth!], 100, 20)).toBe(false);
    expect(painter.depthOf([depth!], 100, 20)).toBe(20);
  });

  it('поднимает дерево перед подножием над телом горы', () => {
    const anchors: IMapSpriteAnchors = {
      of: () => ({
        width: 10,
        height: 10,
        bottomInset: 0,
        baseX: 5,
        ground: [0.95, 1],
        alpha: new Uint8Array(100),
      }),
    };
    const painter = new MapSymbolPainter(anchors);
    const publicId = 'mountain-3';
    cacheImage(painter, publicId, fakeImage(10, 10));
    const mountain = symbol({
      assetPublicId: publicId,
      assetMeta: { code: 'mountain.peak-01', kind: 'mountain', size: 100 },
    });

    const depth = painter.mountainDepth(mountain, () => {});

    // Пиксель прозрачный: дерево стоит перед скалой и рисуется поверх.
    expect(painter.depthOf([depth!], 100, 99)).toBeCloseTo(100.01, 5);
  });
});

type DrawHook = 'save' | 'restore' | 'translate' | 'rotate' | 'scale' | 'drawImage' | 'fillRect';

type RecordingContext = Record<DrawHook, ReturnType<typeof vi.fn>>;

function recordingContext(): RecordingContext {
  return {
    save: vi.fn(),
    restore: vi.fn(),
    translate: vi.fn(),
    rotate: vi.fn(),
    scale: vi.fn(),
    drawImage: vi.fn(),
    fillRect: vi.fn(),
  };
}

function fakeImage(width = 100, height = 100): HTMLImageElement {
  return { naturalWidth: width, naturalHeight: height, src: 'sprite' } as unknown as HTMLImageElement;
}

/** Кладёт картинку в кэш пэйнтера: дальше imageOf вернёт её без загрузки. */
function cacheImage(painter: MapSymbolPainter, publicId: string, image: HTMLImageElement): void {
  (painter as unknown as { images: Map<string, HTMLImageElement> }).images.set(publicId, image);
}

const HOVER_MASK = {
  canvas: {} as HTMLCanvasElement,
  pad: 4,
  sourceWidth: 100,
  sourceHeight: 100,
};

describe('MapSymbolPainter: подсветка наведения', () => {
  it('кладёт силуэт той же рамкой и поворотом, что и спрайт', () => {
    const painter = new MapSymbolPainter();
    const publicId = 'city-1';
    cacheImage(painter, publicId, fakeImage());
    const city = symbol({
      assetPublicId: publicId,
      assetMeta: { code: 'city.wall-01', kind: 'wall', size: 200 },
      rotation: 30,
      mirror: 'x',
    });
    vi.spyOn(painter as unknown as { buildHighlight: () => unknown }, 'buildHighlight').mockReturnValue(HOVER_MASK);

    const sprite = recordingContext();
    painter.paintOne(sprite as unknown as CanvasRenderingContext2D, city, () => {});
    const hover = recordingContext();
    painter.paintHover(hover as unknown as CanvasRenderingContext2D, city, () => {});

    expect(hover.translate.mock.calls).toEqual(sprite.translate.mock.calls);
    expect(hover.rotate.mock.calls).toEqual(sprite.rotate.mock.calls);
    expect(hover.scale.mock.calls).toEqual(sprite.scale.mock.calls);
    // Спрайт 200×200 в точке (100, 100); маска с полем 4 px натуры, то есть 8 мира.
    expect(sprite.drawImage.mock.calls[0]?.slice(1)).toEqual([-100, -200, 200, 200]);
    expect(hover.drawImage.mock.calls[0]?.slice(1)).toEqual([-108, -208, 216, 216]);
  });

  it('строит маску один раз на ассет', () => {
    const painter = new MapSymbolPainter();
    const publicId = 'city-2';
    cacheImage(painter, publicId, fakeImage());
    const city = symbol({ assetPublicId: publicId, assetMeta: { code: 'city.wall-02', kind: 'wall', size: 200 } });
    const build = vi
      .spyOn(painter as unknown as { buildHighlight: () => unknown }, 'buildHighlight')
      .mockReturnValue(HOVER_MASK);

    painter.paintHover(recordingContext() as unknown as CanvasRenderingContext2D, city, () => {});
    painter.paintHover(recordingContext() as unknown as CanvasRenderingContext2D, city, () => {});

    expect(build).toHaveBeenCalledTimes(1);
  });

  it('молчит, пока картинки нет', () => {
    const painter = new MapSymbolPainter();
    const city = symbol({ assetPublicId: null });
    const context = recordingContext();

    expect(() => painter.paintHover(context as unknown as CanvasRenderingContext2D, city, () => {})).not.toThrow();
    expect(context.drawImage).not.toHaveBeenCalled();
  });
});
