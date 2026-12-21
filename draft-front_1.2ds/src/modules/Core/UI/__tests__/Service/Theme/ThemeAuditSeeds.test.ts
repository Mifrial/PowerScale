import { describe, expect, it } from 'vitest';
import { CONTRAST_PAIRS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_PAIRS';
import { CONTRAST_THRESHOLDS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_THRESHOLDS';
import { THEME_COMPILER_CONFIG } from '@/modules/Core/UI/Constant/Theme/Compiler/THEME_COMPILER_CONFIG';
import type { CompiledTheme } from '@/modules/Core/UI/Dto/Theme/CompiledTheme';
import type { SemanticToken } from '@/modules/Core/UI/Enum/Theme/SemanticToken';
import { ColorMathService } from '@/modules/Core/UI/Service/Theme/ColorMathService';
import { ThemeCompiler } from '@/modules/Core/UI/Service/Theme/ThemeCompiler';
import { AUDIT_THEME_SEEDS } from '@/modules/Core/UI/__tests__/Service/Theme/auditThemeSeeds';

const colorMath = new ColorMathService();
const compiler = new ThemeCompiler(colorMath, THEME_COMPILER_CONFIG, CONTRAST_THRESHOLDS);
const NORMALIZED_HEX = /^#[0-9a-f]{6}$/;

function tokenValue(compiled: CompiledTheme, token: SemanticToken): string {
  if (token === 'focus-ring') return compiled.variables['focus-ring-color'];
  if (token === 'shadow-color') return compiled.variables['shadow-color'];

  return compiled.colors[token];
}

describe('аудит-набор seed-ов', () => {
  it('содержит ровно двадцать seed-ов', () => {
    expect(AUDIT_THEME_SEEDS).toHaveLength(20);
  });

  describe.each(AUDIT_THEME_SEEDS.map((seeds, index) => ({ index: index + 1, seeds })))('seed #$index', ({ seeds }) => {
    it('компилируется без исключения', () => {
      expect(() => compiler.compile(seeds)).not.toThrow();
    });

    it('независимой математикой держит порог каждой из 30 обязательных пар', () => {
      const compiled = compiler.compile(seeds);
      for (const [foreground, background, minimum] of CONTRAST_PAIRS) {
        const actual = colorMath.getContrast(tokenValue(compiled, foreground), tokenValue(compiled, background));
        expect(actual, `${foreground}/${background}`).toBeGreaterThanOrEqual(minimum);
      }
    });

    it('divider слабее border по контрасту к surface', () => {
      const compiled = compiler.compile(seeds);
      expect(colorMath.getContrast(compiled.colors.divider, compiled.colors.surface)).toBeLessThan(
        colorMath.getContrast(compiled.colors.border, compiled.colors.surface),
      );
    });

    it('background следует правилу режима', () => {
      const compiled = compiler.compile(seeds);
      const { background, surface } = compiled.colors;
      if (seeds.mode === 'light') {
        expect(background).toBe((seeds.tint ?? seeds.surface).toLowerCase());
      } else {
        // HSL-сдвиг возвращается в 8-битный sRGB: допускаем погрешность одного канала.
        const roundingTolerance = 1 / 255 + 1e-9;
        const surfaceLightness = colorMath.getLightness(surface);
        const gap = surfaceLightness - colorMath.getLightness(background);
        expect(background).not.toBe(surface);
        expect(gap).toBeGreaterThan(0);
        if (surfaceLightness / 2 >= THEME_COMPILER_CONFIG.tintMinGap) {
          expect(gap).toBeGreaterThanOrEqual(THEME_COMPILER_CONFIG.tintMinGap - roundingTolerance);
        }
      }
    });

    it('все цвета палитры нормализованы в #rrggbb', () => {
      const compiled = compiler.compile(seeds);
      for (const [token, value] of Object.entries(compiled.colors)) {
        expect(value, token).toMatch(NORMALIZED_HEX);
      }
      for (const token of ['focus-ring-color', 'shadow-color'] as const) {
        expect(compiled.variables[token], token).toMatch(NORMALIZED_HEX);
      }
      expect(compiled.variables['border-color']).toMatch(NORMALIZED_HEX);
    });

    it('режим скомпилированной темы совпадает с seed', () => {
      const compiled: CompiledTheme = compiler.compile(seeds);
      expect(compiled.dark).toBe(seeds.mode === 'dark');
    });
  });

  it('набор покрывает оба режима, минимальные и полные seed-ы', () => {
    const modes = new Set(AUDIT_THEME_SEEDS.map((seeds) => seeds.mode));
    expect(modes).toEqual(new Set(['light', 'dark']));
    expect(AUDIT_THEME_SEEDS.some((seeds) => seeds.secondary === undefined && seeds.tint === undefined)).toBe(true);
    expect(AUDIT_THEME_SEEDS.some((seeds) => seeds.secondary !== undefined && seeds.tint !== undefined)).toBe(true);
  });
});
