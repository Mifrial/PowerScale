import { describe, expect, it } from 'vitest';
import { THEME_COMPILER_CONFIG } from '@/modules/Core/UI/Constant/Theme/Compiler/THEME_COMPILER_CONFIG';
import { ColorMathService } from '@/modules/Core/UI/Service/Theme/ColorMathService';

const colorMath = new ColorMathService();

function hueOf(hex: string): number {
  const { r, g, b } = colorMath.parseHex(hex);
  const rn = r / 255;
  const gn = g / 255;
  const bn = b / 255;
  const max = Math.max(rn, gn, bn);
  const min = Math.min(rn, gn, bn);
  const delta = max - min;
  if (delta === 0) return 0;
  let hue: number;
  if (max === rn) hue = (gn - bn) / delta + (gn < bn ? 6 : 0);
  else if (max === gn) hue = (bn - rn) / delta + 2;
  else hue = (rn - gn) / delta + 4;

  return hue * 60;
}

describe('ColorMathService', () => {
  describe('parseHex', () => {
    it('разбирает валидный hex и нормализует регистр', () => {
      expect(colorMath.parseHex('#BD1577')).toEqual({ r: 189, g: 21, b: 119 });
      expect(colorMath.parseHex('#bd1577')).toEqual(colorMath.parseHex('#BD1577'));
    });

    it.each(['#abc', 'rgb(0, 0, 0)', '#12345g', '#12345678', '123456'])('отклоняет «%s»', (value) => {
      expect(() => colorMath.parseHex(value)).toThrow(/hex/);
    });
  });

  describe('toHex', () => {
    it('округляет и клампит каналы', () => {
      expect(colorMath.toHex({ r: 0, g: 127.5, b: 300 })).toBe('#0080ff');
    });
  });

  describe('getContrast', () => {
    it('чёрный на белом даёт 21', () => {
      expect(colorMath.getContrast('#000000', '#ffffff')).toBeCloseTo(21, 10);
    });

    it('fairy primary на surface ≈ 5.44', () => {
      expect(colorMath.getContrast('#bd1577', '#fdf2f8')).toBeCloseTo(5.44, 2);
    });

    it('симметричен', () => {
      expect(colorMath.getContrast('#bd1577', '#fdf2f8')).toBe(colorMath.getContrast('#fdf2f8', '#bd1577'));
    });
  });

  describe('mix', () => {
    it('возвращает концы без изменений', () => {
      expect(colorMath.mix('#000000', '#ffffff', 0)).toBe('#000000');
      expect(colorMath.mix('#000000', '#ffffff', 1)).toBe('#ffffff');
    });

    it('в середине даёт средний канал', () => {
      expect(colorMath.mix('#000000', '#ffffff', 0.5)).toBe('#808080');
      expect(colorMath.mix('#102030', '#ffffff', 0.5)).toBe('#889098');
    });
  });

  describe('shiftLightness', () => {
    it('сохраняет hue', () => {
      const original = '#bd1577';
      const shifted = colorMath.shiftLightness(original, 0.15);
      expect(hueOf(shifted)).toBeCloseTo(hueOf(original), 0);
    });

    it('клампит светлоту к краям', () => {
      expect(colorMath.shiftLightness('#ffffff', 0.5)).toBe('#ffffff');
      expect(colorMath.shiftLightness('#000000', -0.5)).toBe('#000000');
      expect(colorMath.getLightness(colorMath.shiftLightness('#808080', 0.1))).toBeGreaterThan(
        colorMath.getLightness('#808080'),
      );
    });
  });

  describe('pickAccessibleOn', () => {
    it('достигает порога на типичной поверхности', () => {
      const result = colorMath.pickAccessibleOn('#fdf2f8', '#bd1577', 7, THEME_COMPILER_CONFIG);
      expect(colorMath.getContrast(result, '#fdf2f8')).toBeGreaterThanOrEqual(7);
    });

    it('выбирает тёмный on для белого hue и светлый on для чёрного', () => {
      const onWhite = colorMath.pickAccessibleOn('#ffffff', '#ffffff', 4.5, THEME_COMPILER_CONFIG);
      const onBlack = colorMath.pickAccessibleOn('#000000', '#000000', 4.5, THEME_COMPILER_CONFIG);
      expect(colorMath.getLightness(onWhite)).toBeLessThan(0.5);
      expect(colorMath.getLightness(onBlack)).toBeGreaterThan(0.5);
    });

    it('бросает на среднесерой поверхности, где порог недостижим', () => {
      expect(() => colorMath.pickAccessibleOn('#767676', '#bd1577', 7, THEME_COMPILER_CONFIG)).toThrow(/on-цвет/);
    });
  });
});
