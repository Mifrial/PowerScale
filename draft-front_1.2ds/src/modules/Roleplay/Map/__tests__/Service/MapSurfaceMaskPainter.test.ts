import { afterEach, describe, expect, it, vi } from 'vitest';
import { MapSurfaceMaskPainter } from '@/modules/Roleplay/Map/Service/MapSurfaceMaskPainter';

interface FakeContext {
  canvas: { width: number; height: number };
  filter: string;
  fillStyle: string;
  globalAlpha: number;
  globalCompositeOperation: string;
  setTransform: (...args: number[]) => void;
  clearRect: () => void;
  fill: () => void;
  getImageData: (x: number, y: number, width: number, height: number) => ImageData;
  putImageData: (image: ImageData) => void;
  fillRect: (x: number, y: number, width: number, height: number) => void;
  drawImage: () => void;
}

/** Маска в тесте крошечная: важен не рисунок, а порядок вызовов холста. */
function fakeScratch(): { context: FakeContext; calls: string[] } {
  const calls: string[] = [];
  const context: FakeContext = {
    canvas: { width: 0, height: 0 },
    filter: 'none',
    fillStyle: '',
    globalAlpha: 1,
    globalCompositeOperation: 'source-over',
    setTransform: (...args: number[]) => calls.push(`setTransform:${args.join(',')}`),
    clearRect: () => calls.push('clearRect'),
    fill: () => calls.push('fill'),
    getImageData: (_x, _y, width, height) => ({
      data: new Uint8ClampedArray(width * height * 4).fill(255),
      width,
      height,
      colorSpace: 'srgb',
    }),
    putImageData: () => calls.push('putImageData'),
    fillRect: (_x, _y, width, height) => calls.push(`fillRect:${width}x${height}`),
    drawImage: () => calls.push('drawImage'),
  };

  return { context, calls };
}

function fakeTarget(): { target: CanvasRenderingContext2D; calls: string[] } {
  const calls: string[] = [];

  return {
    target: {
      canvas: { width: 400, height: 300 },
      filter: 'none',
      globalAlpha: 1,
      save: () => calls.push('save'),
      restore: () => calls.push('restore'),
      setTransform: () => calls.push('setTransform'),
      drawImage: () => calls.push('drawImage'),
      fill: () => calls.push('fill'),
      // Мир сжат вдвое: именно на таком зуме маска раньше резалась.
      getTransform: () => ({ a: 0.5, b: 0, c: 0, d: 0.5, e: 0, f: 0 }),
    } as unknown as CanvasRenderingContext2D,
    calls,
  };
}

function paint(painter: MapSurfaceMaskPainter, target: CanvasRenderingContext2D): void {
  painter.paint(target, {
    path: {} as Path2D,
    color: '#cfbf57',
    alpha: 1,
    feather: 2,
    bounds: { minX: 0, minY: 0, maxX: 200, maxY: 200 },
  });
}

afterEach(() => {
  vi.restoreAllMocks();
});

describe('MapSurfaceMaskPainter', () => {
  it('красит маску в пикселях холста, а не в координатах мира', () => {
    const scratch = fakeScratch();
    vi.spyOn(document, 'createElement').mockReturnValue({
      width: 0,
      height: 0,
      getContext: () => scratch.context,
    } as unknown as HTMLCanvasElement);
    const { target } = fakeTarget();

    paint(new MapSurfaceMaskPainter(), target);

    // Заливка цветом обязана идти один в один с пикселями маски: под мировым
    // трансформом `source-in` накрыл бы часть холста и стёр остальное.
    const colorFill = scratch.calls.findIndex((call) => call.startsWith('fillRect:'));
    expect(colorFill).toBeGreaterThan(-1);
    const before = scratch.calls
      .slice(0, colorFill)
      .filter((call) => call.startsWith('setTransform'))
      .pop();
    expect(before).toBe('setTransform:1,0,0,1,0,0');
  });

  it('без пиксельного холста падает на ровную растушёвку', () => {
    vi.spyOn(document, 'createElement').mockReturnValue({
      width: 0,
      height: 0,
      getContext: () => null,
    } as unknown as HTMLCanvasElement);
    const { target, calls } = fakeTarget();

    paint(new MapSurfaceMaskPainter(), target);

    expect(calls).toEqual(['save', 'fill', 'restore']);
  });

  it('режет готовый слой маской и не считает её дважды за кадр', () => {
    const scratch = fakeScratch();
    vi.spyOn(document, 'createElement').mockReturnValue({
      width: 0,
      height: 0,
      getContext: () => scratch.context,
    } as unknown as HTMLCanvasElement);
    const { target, calls } = fakeTarget();
    const painter = new MapSurfaceMaskPainter();
    let drawn = 0;
    const clip = {
      path: {} as Path2D,
      feather: 2,
      bounds: { minX: 0, minY: 0, maxX: 200, maxY: 200 },
      cacheKey: 'field:7',
    };

    painter.paintClipped(target, clip, () => {
      drawn += 1;
    });
    painter.paintClipped(target, clip, () => {
      drawn += 1;
    });

    // Подложка и борозды рисуются оба раза, а маска пути засекается один раз.
    expect(drawn).toBe(2);
    expect(scratch.calls.filter((call) => call === 'fill')).toHaveLength(1);
    expect(calls.filter((call) => call === 'drawImage')).toHaveLength(2);
  });

  it('сбрасывает кэш масок между кадрами', () => {
    const scratch = fakeScratch();
    vi.spyOn(document, 'createElement').mockReturnValue({
      width: 0,
      height: 0,
      getContext: () => scratch.context,
    } as unknown as HTMLCanvasElement);
    const { target } = fakeTarget();
    const painter = new MapSurfaceMaskPainter();
    const clip = {
      path: {} as Path2D,
      feather: 2,
      bounds: { minX: 0, minY: 0, maxX: 200, maxY: 200 },
      cacheKey: 'field:7',
    };
    const draw = () => undefined;

    painter.paintClipped(target, clip, draw);
    painter.clearMasks();
    painter.paintClipped(target, clip, draw);

    expect(scratch.calls.filter((call) => call === 'fill')).toHaveLength(2);
  });
});
