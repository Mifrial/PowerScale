import { describe, expect, it } from 'vitest';
import { MapSymbolContourFitter } from '@/modules/Roleplay/Map/Service/MapSymbolContourFitter';

/** Альфа-маска с непрозрачным кругом. */
function disk(width: number, height: number, centerX: number, centerY: number, radius: number): Uint8Array {
  const alpha = new Uint8Array(width * height);
  for (let y = 0; y < height; y += 1) {
    for (let x = 0; x < width; x += 1) {
      if (Math.hypot(x - centerX, y - centerY) <= radius) alpha[y * width + x] = 255;
    }
  }

  return alpha;
}

describe('MapSymbolContourFitter', () => {
  it('сводит силуэт к гладкому контуру из десятка вершин', () => {
    const fitter = new MapSymbolContourFitter();
    const fitted = fitter.fit(disk(200, 100, 100, 50, 30), 200, 100, { size: 90, bottomInset: 0 });

    expect(fitted).not.toBeNull();
    expect(fitted?.path).toHaveLength(12);
    expect(fitted?.handles).toHaveLength(12);
    // Круг в пикселях остаётся кругом в локальных единицах: 30 px × 0.9.
    for (const [x, y] of fitted?.path ?? []) {
      expect(Math.abs(Math.hypot(x, y + 45) - 30 * 0.9 * 1.03)).toBeLessThan(1.5);
    }
    for (const handle of fitted?.handles ?? []) {
      expect(Math.hypot(handle.out[0], handle.out[1])).toBeGreaterThan(1);
    }
  });

  it('учитывает прозрачное поле под основанием', () => {
    const fitter = new MapSymbolContourFitter();
    const fitted = fitter.fit(disk(200, 100, 100, 40, 30), 200, 100, { size: 90, bottomInset: 10 });

    // Центр силуэта остаётся на месте: поправка на поле сокращает сдвиг.
    for (const [x, y] of fitted?.path ?? []) {
      expect(Math.abs(Math.hypot(x, y + 45) - 30 * 0.9 * 1.03)).toBeLessThan(1.5);
    }
  });

  it('не строит контур по пустой маске', () => {
    const fitter = new MapSymbolContourFitter();

    expect(fitter.fit(new Uint8Array(200 * 100), 200, 100, { size: 90, bottomInset: 0 })).toBeNull();
    expect(fitter.fit(new Uint8Array(10), 200, 100, { size: 90, bottomInset: 0 })).toBeNull();
  });
});
