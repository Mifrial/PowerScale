import { describe, expect, it } from 'vitest';
import { spriteAnchorFromAlpha } from '@/modules/Roleplay/Map/Service/MapSpriteAnchorService';

/** RGBA-полотно с заданными непрозрачными пикселями. */
function pixels(width: number, height: number, opaque: [number, number][], alpha = 255): Uint8ClampedArray {
  const data = new Uint8ClampedArray(width * height * 4);
  for (const [x, y] of opaque) {
    data[(y * width + x) * 4 + 3] = alpha;
  }

  return data;
}

describe('spriteAnchorFromAlpha', () => {
  it('ставит основание на последнюю видимую строку и центрирует по стволу', () => {
    const anchor = spriteAnchorFromAlpha(
      pixels(10, 12, [
        [4, 11],
        [5, 11],
        [4, 10],
        [5, 10],
      ]),
      10,
      12,
    );

    expect(anchor.bottomInset).toBe(0);
    expect(anchor.baseX).toBe(4.5);
    expect(anchor.width).toBe(10);
    expect(anchor.height).toBe(12);
  });

  it('видит прозрачное поле снизу — из-за него дерево висело над тенью', () => {
    const anchor = spriteAnchorFromAlpha(
      pixels(10, 12, [
        [4, 8],
        [5, 8],
        [4, 9],
        [5, 9],
      ]),
      10,
      12,
    );

    expect(anchor.bottomInset).toBe(2);
    expect(anchor.baseX).toBe(4.5);
  });

  it('мягкую бахрому не считает стволом', () => {
    const data = pixels(10, 12, [
      [4, 9],
      [5, 9],
    ]);
    data[(10 * 10 + 2) * 4 + 3] = 20;

    const anchor = spriteAnchorFromAlpha(data, 10, 12);

    expect(anchor.baseX).toBe(4.5);
  });

  it('измеряет подножие по столбцам спрайта', () => {
    const anchor = spriteAnchorFromAlpha(
      pixels(10, 12, [
        [1, 10],
        [5, 7],
        [8, 11],
      ]),
      10,
      12,
    );
    const ground = anchor.ground ?? [];
    const at = (x: number) => ground[Math.round((x / 9) * (ground.length - 1))];

    expect(ground.length).toBeGreaterThan(1);
    expect(at(1)).toBeCloseTo(11 / 12, 5);
    expect(at(5)).toBeCloseTo(8 / 12, 5);
    expect(at(8)).toBeCloseTo(12 / 12, 5);
  });

  it('не берёт за подножие одиночную бахрому на краю', () => {
    const width = 30;
    const height = 100;
    const opaque: [number, number][] = [
      [0, 40],
      [1, 40],
      [2, 40],
    ];
    for (let x = 3; x < width; x += 1) {
      for (let y = 94; y < 97; y += 1) opaque.push([x, y]);
    }

    const anchor = spriteAnchorFromAlpha(pixels(width, height, opaque), width, height);

    // Левая точка контура взята с настоящего основания, а не с усика на y=40.
    expect(anchor.ground?.[0]).toBeCloseTo(97 / 100, 5);
  });

  it('для пустой картинки возвращает безопасный центр', () => {
    const anchor = spriteAnchorFromAlpha(pixels(10, 12, []), 10, 12);

    expect(anchor).toMatchObject({ bottomInset: 0, baseX: 5, width: 10, height: 12, ground: [] });
  });
});
