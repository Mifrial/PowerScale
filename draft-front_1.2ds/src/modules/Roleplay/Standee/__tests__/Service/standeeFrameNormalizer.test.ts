import { describe, expect, it } from 'vitest';
import {
  alphaBounds,
  feetCenterOf,
  feetRowOf,
  missingStandeeViews,
  neckRowOf,
  preparedCanvasOf,
  rowWidths,
  sourceScaleOf,
  type StandeeAlphaMask,
} from '@/modules/Roleplay/Standee/Service/StandeeFrameNormalizer';

/** Маска из списка прямоугольников: [x, y, width, height]. */
function maskOf(width: number, height: number, rects: number[][]): StandeeAlphaMask {
  const alpha = new Uint8ClampedArray(width * height);
  for (const [x, y, rectWidth, rectHeight] of rects) {
    for (let row = y; row < y + rectHeight; row += 1) {
      for (let column = x; column < x + rectWidth; column += 1) {
        alpha[row * width + column] = 255;
      }
    }
  }

  return { width, height, alpha };
}

describe('StandeeFrameNormalizer: чистые функции', () => {
  it('находит видимую рамку и пустой кадр', () => {
    const mask = maskOf(20, 30, [[3, 5, 4, 6]]);

    expect(alphaBounds(mask)).toEqual({ x: 3, y: 5, width: 4, height: 6 });
    expect(alphaBounds(maskOf(10, 10, []))).toBeNull();
  });

  it('считает ширину строк и нижнюю видимую строку', () => {
    const mask = maskOf(10, 12, [
      [2, 4, 6, 1],
      [3, 8, 4, 1],
    ]);

    expect(rowWidths(mask).slice(4, 9)).toEqual([6, 0, 0, 0, 4]);
    expect(feetRowOf(rowWidths(mask))).toBe(8);
  });

  it('ищет шею как самую узкую строку между головой и плечами', () => {
    const widths = [20, 20, 20, 10, 4, 6, 12, 14, 15, 16, 17, 18, 19, 20, 20, 20, 20, 20, 20, 20];

    expect(neckRowOf(widths)).toBe(4);
  });

  it('берёт центр ступней по нижней полосе', () => {
    const mask = maskOf(20, 20, [[4, 15, 4, 4]]);

    expect(feetCenterOf(mask, 18)).toBe(5.5);
  });

  it('масштабирует по шее и по габариту', () => {
    const mask = maskOf(40, 100, [[10, 10, 20, 80]]);

    const neck = sourceScaleOf(mask, 'manual', { neck: 20, feet: 89 }, 138, 180);
    expect(neck.factor).toBeCloseTo(2, 6);

    const byBounds = sourceScaleOf(mask, 'bbox', undefined, 144, 100);
    expect(byBounds.factor).toBeCloseTo(1.25, 6);
  });

  it('проверяет общий холст готовых кадров и берёт якорь по переднему виду', () => {
    const front = maskOf(40, 100, [[10, 20, 20, 60]]);
    const side = maskOf(40, 100, [[12, 30, 16, 50]]);
    const geometry = preparedCanvasOf([
      { view: 'front', width: 40, height: 100, mask: front },
      { view: 'side', width: 40, height: 100, mask: side },
    ]);

    expect(geometry).toEqual({ width: 40, height: 100, anchorX: 20, anchorY: 80, designHeight: 60 });
  });

  it('считает недостающими только обязательные виды', () => {
    const file = new File([], 'frame.png', { type: 'image/png' });

    expect(
      missingStandeeViews([
        { view: 'front', file },
        { view: 'front34Mirror', file },
      ]),
    ).toEqual(['front34', 'side', 'back34', 'back']);
  });

  it('отклоняет готовые кадры разного размера', () => {
    const mask = maskOf(40, 100, [[10, 20, 20, 60]]);

    expect(() =>
      preparedCanvasOf([
        { view: 'front', width: 40, height: 100, mask },
        { view: 'side', width: 41, height: 100, mask },
      ]),
    ).toThrow(/другого размера/);
  });
});
