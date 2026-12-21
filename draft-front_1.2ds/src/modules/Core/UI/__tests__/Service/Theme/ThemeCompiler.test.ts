import { describe, expect, it } from 'vitest';
import { CONTRAST_PAIRS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_PAIRS';
import { CONTRAST_THRESHOLDS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_THRESHOLDS';
import { THEME_COMPILER_CONFIG } from '@/modules/Core/UI/Constant/Theme/Compiler/THEME_COMPILER_CONFIG';
import { SEMANTIC_TOKENS } from '@/modules/Core/UI/Constant/Theme/Token/SEMANTIC_TOKENS';
import type { ContrastThresholds } from '@/modules/Core/UI/Dto/Theme/ContrastThresholds';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { ThemePalette } from '@/modules/Core/UI/Dto/Theme/ThemePalette';
import type { SemanticToken } from '@/modules/Core/UI/Enum/Theme/SemanticToken';
import { ColorMathService } from '@/modules/Core/UI/Service/Theme/ColorMathService';
import { ThemeCompiler } from '@/modules/Core/UI/Service/Theme/ThemeCompiler';
import { CANON_THEME_FIXTURES } from '@/modules/Core/UI/__tests__/Service/Theme/canonThemeFixtures';

// Канонические пороги §4.2 захардкожены: тест-оракул не должен зеркалить константу компилятора.
const CANON_THRESHOLDS: ContrastThresholds = {
  text: 4.5,
  largeText: 3,
  border: 1.4,
  borderStrong: 3,
  onSurface: 7,
  scrollbar: 1.5,
};
const colorMath = new ColorMathService();
const compiler = new ThemeCompiler(colorMath, THEME_COMPILER_CONFIG, CANON_THRESHOLDS);
const HEX_COLOR = /^#[0-9a-f]{6}$/;

const EDGE_FIXTURES: readonly { ref: string; seeds: ThemeSeeds }[] = [
  { ref: 'minimal-light', seeds: { schemaVersion: 1, mode: 'light', primary: '#1565c0', surface: '#fafafa' } },
  { ref: 'minimal-dark', seeds: { schemaVersion: 1, mode: 'dark', primary: '#ff9ecb', surface: '#1e1620' } },
  {
    ref: 'far-tint-dark',
    seeds: { schemaVersion: 1, mode: 'dark', primary: '#ff7ac8', surface: '#201320', tint: '#050505' },
  },
  {
    ref: 'surface-boundary-light',
    seeds: { schemaVersion: 1, mode: 'light', primary: '#5a2d80', surface: '#fefefe' },
  },
  {
    ref: 'surface-boundary-dark',
    seeds: { schemaVersion: 1, mode: 'dark', primary: '#c9d8ff', surface: '#0f0f0f' },
  },
];

const CANON_CONTRAST_PAIRS: [SemanticToken, SemanticToken, number][] = [
  ['on-primary', 'primary', CANON_THRESHOLDS.text],
  ['on-secondary', 'secondary', CANON_THRESHOLDS.text],
  ['on-error', 'error', CANON_THRESHOLDS.text],
  ['on-warning', 'warning', CANON_THRESHOLDS.text],
  ['on-success', 'success', CANON_THRESHOLDS.text],
  ['on-info', 'info', CANON_THRESHOLDS.text],
  ['on-primary-container', 'primary-container', CANON_THRESHOLDS.text],
  ['on-error-container', 'error-container', CANON_THRESHOLDS.text],
  ['on-warning-container', 'warning-container', CANON_THRESHOLDS.text],
  ['on-success-container', 'success-container', CANON_THRESHOLDS.text],
  ['on-info-container', 'info-container', CANON_THRESHOLDS.text],
  ['on-primary', 'primary-hover', CANON_THRESHOLDS.text],
  ['on-surface', 'surface', CANON_THRESHOLDS.onSurface],
  ['on-surface', 'background', CANON_THRESHOLDS.onSurface],
  ['on-background', 'background', CANON_THRESHOLDS.onSurface],
  ['on-surface', 'surface-raised', CANON_THRESHOLDS.text],
  ['on-surface-variant', 'surface', CANON_THRESHOLDS.text],
  ['on-surface-variant', 'surface-variant', CANON_THRESHOLDS.text],
  ['primary', 'surface', CANON_THRESHOLDS.text],
  ['primary', 'background', CANON_THRESHOLDS.text],
  ['secondary', 'surface', CANON_THRESHOLDS.text],
  ['secondary', 'background', CANON_THRESHOLDS.text],
  ['error', 'surface', CANON_THRESHOLDS.largeText],
  ['warning', 'surface', CANON_THRESHOLDS.largeText],
  ['success', 'surface', CANON_THRESHOLDS.largeText],
  ['info', 'surface', CANON_THRESHOLDS.largeText],
  ['border', 'surface', CANON_THRESHOLDS.border],
  ['border-strong', 'surface', CANON_THRESHOLDS.borderStrong],
  ['focus-ring', 'background', CANON_THRESHOLDS.borderStrong],
  ['on-surface-inverse', 'surface-inverse', CANON_THRESHOLDS.text],
];

const BASE_SEED: ThemeSeeds = {
  schemaVersion: 1,
  mode: 'light',
  primary: '#bd1577',
  surface: '#fdf2f8',
  secondary: '#7b4bb7',
  tint: '#f9dcec',
};

function withSeed(overrides: Record<string, unknown>): ThemeSeeds {
  return { ...BASE_SEED, ...overrides } as ThemeSeeds;
}

function describeSeedFixtures(fixtures: readonly { ref: string; seeds: ThemeSeeds }[]): void {
  describe.each(fixtures)('$ref', ({ seeds }) => {
    it('доставляет 39 токенов: 37 colors + focus-ring/shadow-color в variables', () => {
      const compiled = compiler.compile(seeds);
      expect(Object.keys(compiled.colors)).toHaveLength(37);
      const delivered = new Set<string>([...Object.keys(compiled.colors), 'focus-ring', 'shadow-color']);
      expect(delivered.size).toBe(39);
      expect([...delivered].sort()).toEqual([...SEMANTIC_TOKENS].sort());
      expect(Object.keys(compiled.variables).sort()).toEqual(
        ['border-color', 'border-opacity', 'focus-ring-color', 'shadow-color'].sort(),
      );
      expect(compiled.variables['border-color']).toBe(compiled.colors.border);
      expect(compiled.variables['border-opacity']).toBe(1);
      expect('focus-ring' in compiled.colors).toBe(false);
      expect('shadow-color' in compiled.colors).toBe(false);
    });

    it('отдаёт только нормализованные #rrggbb', () => {
      const compiled = compiler.compile(seeds);
      for (const value of Object.values(compiled.colors)) {
        expect(value).toMatch(HEX_COLOR);
      }
      for (const value of Object.values(compiled.variables)) {
        if (typeof value === 'string') expect(value).toMatch(HEX_COLOR);
      }
    });

    it('выставляет dark по mode', () => {
      expect(compiler.compile(seeds).dark).toBe(seeds.mode === 'dark');
    });

    it('держит контрастные пары §6.4', () => {
      const compiled = compiler.compile(seeds);
      const palette: ThemePalette = {
        ...compiled.colors,
        'focus-ring': compiled.variables['focus-ring-color'],
        'shadow-color': compiled.variables['shadow-color'],
      };
      for (const [foreground, background, minimum] of CANON_CONTRAST_PAIRS) {
        const actual = colorMath.getContrast(palette[foreground], palette[background]);
        expect(actual, `${foreground}/${background}`).toBeGreaterThanOrEqual(minimum);
      }
    });

    it('держит divider слабее border и surface-raised светлее surface', () => {
      const compiled = compiler.compile(seeds);
      const surface = compiled.colors.surface;
      expect(colorMath.getContrast(compiled.colors.divider, surface)).toBeLessThan(
        colorMath.getContrast(compiled.colors.border, surface),
      );
      expect(colorMath.getLightness(compiled.colors['surface-raised'])).toBeGreaterThan(
        colorMath.getLightness(surface),
      );
    });

    it('держит зазор фона: производный 4–8%, принятый tint не меньше 4%', () => {
      if (seeds.mode !== 'dark') return;
      const compiled = compiler.compile(seeds);
      const surfaceLightness = colorMath.getLightness(compiled.colors.surface);
      const gap = surfaceLightness - colorMath.getLightness(compiled.colors.background);
      expect(gap).toBeGreaterThan(0);
      // Явный tint — осознанный seed: канон §5.2 гарантирует 4–8% только производному фону.
      if (seeds.tint && compiled.colors.background === seeds.tint) {
        expect(gap).toBeGreaterThanOrEqual(0.04);

        return;
      }
      expect(gap).toBeLessThanOrEqual(0.08);
      // У почти чёрной поверхности запас светлоты меньше 4%: формула канона ограничена L/2.
      if (surfaceLightness >= 0.08) expect(gap).toBeGreaterThanOrEqual(0.04);
    });

    it('держит scrollbar в коридоре видимости', () => {
      const compiled = compiler.compile(seeds);
      const surface = compiled.colors.surface;
      const scrollbarContrast = colorMath.getContrast(compiled.colors.scrollbar, surface);
      expect(scrollbarContrast).toBeGreaterThanOrEqual(CANON_THRESHOLDS.scrollbar);
      expect(scrollbarContrast).toBeLessThanOrEqual(colorMath.getContrast(compiled.colors.primary, surface));
    });

    it('детерминирован и не мутирует seed', () => {
      const snapshot = structuredClone(seeds);
      const first = compiler.compile(seeds);
      const second = compiler.compile(seeds);
      expect(second).toEqual(first);
      expect(seeds).toEqual(snapshot);
    });
  });
}

describe('ThemeCompiler', () => {
  it('канонические пороги теста совпадают с CONTRAST_THRESHOLDS', () => {
    expect(CONTRAST_THRESHOLDS).toEqual(CANON_THRESHOLDS);
  });

  it('CONTRAST_PAIRS совпадает с каноническими парами и порогами', () => {
    expect(CONTRAST_PAIRS).toEqual(CANON_CONTRAST_PAIRS);
  });

  it.each([...CANON_THEME_FIXTURES, ...EDGE_FIXTURES])(
    'resolveBackground «$ref» совпадает с compiled.colors.background',
    ({ seeds }) => {
      expect(compiler.resolveBackground(seeds)).toBe(compiler.compile(seeds).colors.background);
    },
  );

  describeSeedFixtures(CANON_THEME_FIXTURES);
  describeSeedFixtures(EDGE_FIXTURES);

  describe.each(CANON_THEME_FIXTURES)('$ref: текстовая роль feedback', ({ seeds }) => {
    it('держит error/warning/success/info к surface не ниже 4.5', () => {
      const compiled = compiler.compile(seeds);
      for (const family of ['error', 'warning', 'success', 'info'] as const) {
        expect(
          colorMath.getContrast(compiled.colors[family], compiled.colors.surface),
          `${family}/surface`,
        ).toBeGreaterThanOrEqual(CANON_THRESHOLDS.text);
      }
    });
  });

  describe('явный tint', () => {
    it('в светлой теме background равен tint', () => {
      const compiled = compiler.compile({
        schemaVersion: 1,
        mode: 'light',
        primary: '#bd1577',
        surface: '#fdf2f8',
        tint: '#f9dcec',
      });
      expect(compiled.colors.background).toBe('#f9dcec');
    });

    it('в тёмной теме background равен tint, если tint заметно отличается от surface', () => {
      const compiled = compiler.compile({
        schemaVersion: 1,
        mode: 'dark',
        primary: '#8ab4ff',
        surface: '#141a26',
        tint: '#0b0f17',
      });
      expect(compiled.colors.background).toBe('#0b0f17');
    });
  });

  describe('негативные seed', () => {
    const INVALID_SEEDS: { name: string; seeds: ThemeSeeds; message: RegExp }[] = [
      { name: 'неизвестный mode', seeds: withSeed({ mode: 'sepia' }), message: /mode/ },
      { name: 'нет primary', seeds: withSeed({ primary: undefined }), message: /primary/ },
      { name: 'нет surface', seeds: withSeed({ surface: undefined }), message: /surface/ },
      { name: 'чужой schemaVersion', seeds: withSeed({ schemaVersion: 2 }), message: /schemaVersion/ },
      { name: 'битый hex', seeds: withSeed({ primary: '#abc' }), message: /primary/ },
      { name: 'лишний ключ', seeds: withSeed({ accent: '#ffffff' }), message: /accent/ },
      { name: 'чистый #ffffff в surface', seeds: withSeed({ surface: '#ffffff' }), message: /surface/ },
      { name: 'чистый #000000 в tint', seeds: withSeed({ mode: 'dark', tint: '#000000' }), message: /tint/ },
      {
        name: 'низкий контраст primary/surface',
        seeds: withSeed({ primary: '#b0b0b0', surface: '#fafafa' }),
        message: /primary\/surface|border-strong\/surface|Контраст/,
      },
      {
        name: 'среднесерый surface',
        seeds: withSeed({ primary: '#ffffff', surface: '#767676' }),
        message: /on-цвет|контраст/,
      },
    ];

    it.each(INVALID_SEEDS)('отклоняет $name', ({ seeds, message }) => {
      expect(() => compiler.compile(seeds)).toThrow(message);
    });
  });

  describe('on-* и фиксированные семейства', () => {
    it('белый primary получает тёмный on-primary', () => {
      const compiled = compiler.compile({ schemaVersion: 1, mode: 'dark', primary: '#ffffff', surface: '#141a26' });
      expect(colorMath.getLightness(compiled.colors['on-primary'])).toBeLessThan(0.5);
      expect(colorMath.getContrast(compiled.colors['on-primary'], compiled.colors.primary)).toBeGreaterThanOrEqual(
        CANON_THRESHOLDS.text,
      );
    });

    it('чёрный primary получает светлый on-primary', () => {
      const compiled = compiler.compile({ schemaVersion: 1, mode: 'light', primary: '#000000', surface: '#fdf2f8' });
      expect(colorMath.getLightness(compiled.colors['on-primary'])).toBeGreaterThan(0.5);
      expect(colorMath.getContrast(compiled.colors['on-primary'], compiled.colors.primary)).toBeGreaterThanOrEqual(
        CANON_THRESHOLDS.text,
      );
    });

    it('family-цвета feedback не зависят от primary', () => {
      const first = compiler.compile({ schemaVersion: 1, mode: 'light', surface: '#fafafa', primary: '#1565c0' });
      const second = compiler.compile({ schemaVersion: 1, mode: 'light', surface: '#fafafa', primary: '#6f5119' });
      const familyKeys = [
        'error',
        'on-error',
        'error-container',
        'on-error-container',
        'warning',
        'on-warning',
        'warning-container',
        'on-warning-container',
        'success',
        'on-success',
        'success-container',
        'on-success-container',
        'info',
        'on-info',
        'info-container',
        'on-info-container',
      ] as const;
      for (const key of familyKeys) {
        expect(first.colors[key], key).toBe(second.colors[key]);
      }
    });
  });
});
