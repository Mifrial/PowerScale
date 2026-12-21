import { describe, expect, it } from 'vitest';
import { CONTRAST_THRESHOLDS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_THRESHOLDS';
import { THEME_COMPILER_CONFIG } from '@/modules/Core/UI/Constant/Theme/Compiler/THEME_COMPILER_CONFIG';
import { THEME_EDITOR_CONFIG } from '@/modules/Core/UI/Constant/Theme/Editor/THEME_EDITOR_CONFIG';
import { SEMANTIC_TOKENS } from '@/modules/Core/UI/Constant/Theme/Token/SEMANTIC_TOKENS';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import type { ThemeSeedCheck } from '@/modules/Core/UI/Dto/Theme/ThemeSeedCheck';
import type { ThemeSeedIssue } from '@/modules/Core/UI/Dto/Theme/ThemeSeedIssue';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { ThemeSeedIssueCode } from '@/modules/Core/UI/Enum/Theme/ThemeSeedIssueCode';
import { ColorMathService } from '@/modules/Core/UI/Service/Theme/ColorMathService';
import { ThemeCompiler } from '@/modules/Core/UI/Service/Theme/ThemeCompiler';
import { ThemeSeedAdvisor } from '@/modules/Core/UI/Service/Theme/ThemeSeedAdvisor';
import { ThemeSeedsValidator } from '@/modules/Core/UI/Service/Theme/ThemeSeedsValidator';
import { CANON_THEME_FIXTURES } from '@/modules/Core/UI/__tests__/Service/Theme/canonThemeFixtures';

const colorMath = new ColorMathService();
const compiler = new ThemeCompiler(colorMath, THEME_COMPILER_CONFIG, CONTRAST_THRESHOLDS);
const advisor = new ThemeSeedAdvisor(
  colorMath,
  compiler,
  new ThemeSeedsValidator(),
  CONTRAST_THRESHOLDS,
  THEME_EDITOR_CONFIG,
);

const MINIMAL: ThemeSeeds = { schemaVersion: 1, mode: 'light', primary: '#bd1577', surface: '#fdf2f8' };

function errorOf(value: unknown): ThemeApiError {
  try {
    advisor.sanitize(value);
  } catch (error) {
    if (error instanceof ThemeApiError) return error;
    throw error;
  }
  throw new Error('ожидалась ThemeApiError');
}

function issuesOf(result: ThemeSeedCheck, code: ThemeSeedIssueCode): ThemeSeedIssue[] {
  return result.issues.filter((issue) => issue.code === code);
}

describe('ThemeSeedAdvisor', () => {
  describe('sanitize', () => {
    it('приводит hex к нижнему регистру и сохраняет порядок канонических ключей', () => {
      const result = advisor.sanitize({
        schemaVersion: 1,
        mode: 'dark',
        primary: '#FF7AC8',
        surface: '#201320',
        tint: '#120A11',
      });
      expect(result).toEqual({
        schemaVersion: 1,
        mode: 'dark',
        primary: '#ff7ac8',
        surface: '#201320',
        tint: '#120a11',
      });
      expect(Object.keys(result)).toEqual(['schemaVersion', 'mode', 'primary', 'surface', 'tint']);
    });

    it('не добавляет отсутствующий опциональный ключ', () => {
      const result = advisor.sanitize(MINIMAL);
      expect(result).toEqual(MINIMAL);
      expect('secondary' in result).toBe(false);
      expect('tint' in result).toBe(false);
    });

    it('отклоняет пустую строку опционального поля', () => {
      expect(errorOf({ ...MINIMAL, secondary: '' }).code).toBe('THEME_INVALID');
      expect(errorOf({ ...MINIMAL, tint: '' }).code).toBe('THEME_INVALID');
    });

    it.each([
      { name: 'лишний ключ', value: { ...MINIMAL, contrast: 4.5 } },
      { name: 'битый hex', value: { ...MINIMAL, primary: '#abc' } },
      { name: 'чужой mode', value: { ...MINIMAL, mode: 'sepia' } },
      { name: 'чужая schemaVersion', value: { ...MINIMAL, schemaVersion: 2 } },
      { name: 'не объект', value: null },
    ])('отклоняет seed ($name)', ({ value }) => {
      expect(errorOf(value).code).toBe('THEME_INVALID');
    });
  });

  describe('check на канонических seed', () => {
    it.each(CANON_THEME_FIXTURES)('$ref: нет ошибок, палитра из 39 токенов', ({ seeds }) => {
      const result = advisor.check(seeds);
      expect(result.issues.filter((issue) => issue.severity === 'error')).toEqual([]);
      expect(result.compiled).not.toBeNull();
      expect(result.palette).not.toBeNull();
      expect(Object.keys(result.palette ?? {})).toHaveLength(39);
      expect(Object.keys(result.palette ?? {}).sort()).toEqual([...SEMANTIC_TOKENS].sort());
      expect(result.seeds).toEqual(seeds);
    });
  });

  describe('крайние и средние seed', () => {
    it('чистый #ffffff в surface светлой темы', () => {
      const result = advisor.check({ ...MINIMAL, surface: '#ffffff' });
      expect(issuesOf(result, 'surface-extreme')).toEqual([
        expect.objectContaining({ severity: 'error', field: 'surface' }),
      ]);
      expect(result.palette).toBeNull();
    });

    it('чистый #000000 в surface тёмной темы', () => {
      const result = advisor.check({ schemaVersion: 1, mode: 'dark', primary: '#ff7ac8', surface: '#000000' });
      expect(issuesOf(result, 'surface-extreme')).toEqual([
        expect.objectContaining({ severity: 'error', field: 'surface' }),
      ]);
    });

    it('чистый крайний цвет в tint', () => {
      const result = advisor.check({ ...MINIMAL, tint: '#ffffff' });
      expect(issuesOf(result, 'surface-extreme')).toEqual([expect.objectContaining({ field: 'tint' })]);
    });

    it('средняя поверхность: даже чёрный и белый не дают 7:1', () => {
      const result = advisor.check({ schemaVersion: 1, mode: 'light', primary: '#1565c0', surface: '#767676' });
      expect(issuesOf(result, 'surface-mid')).toEqual([
        expect.objectContaining({ severity: 'error', field: 'surface' }),
      ]);
      expect(result.palette).toBeNull();
    });

    it('средний primary: компилятор не подбирает on-цвет, ошибка не теряется', () => {
      const result = advisor.check({ schemaVersion: 1, mode: 'light', primary: '#767676', surface: '#fafafa' });
      expect(result.palette).toBeNull();
      expect(result.issues).toEqual(
        expect.arrayContaining([
          expect.objectContaining({
            code: 'contrast',
            severity: 'error',
            field: null,
            message: expect.stringContaining('on-цвет'),
          }),
        ]),
      );
    });
  });

  describe('прямые пары seed', () => {
    it('низкий контраст primary/surface отдаёт пару и числа', () => {
      const result = advisor.check({ schemaVersion: 1, mode: 'light', primary: '#b0b0b0', surface: '#fafafa' });
      const issue = issuesOf(result, 'contrast').find((item) => item.pair === 'primary/surface');
      expect(issue).toEqual(
        expect.objectContaining({ severity: 'error', field: 'primary', required: CONTRAST_THRESHOLDS.text }),
      );
      expect(issue?.actual).toBeLessThan(CONTRAST_THRESHOLDS.text);
      expect(issue?.message).toContain((issue?.actual ?? 0).toFixed(2));
    });

    it('низкий контраст primary/background к tint', () => {
      const result = advisor.check({ ...MINIMAL, tint: '#f0b8d8' });
      const issue = issuesOf(result, 'contrast').find((item) => item.pair === 'primary/background');
      expect(issue).toEqual(expect.objectContaining({ severity: 'error', field: 'primary' }));
      expect(issue?.actual).toBeCloseTo(3.55, 1);
    });

    it('низкий контраст secondary к surface и background', () => {
      const result = advisor.check({ ...MINIMAL, secondary: '#e8d0e0' });
      expect(issuesOf(result, 'contrast').map((issue) => issue.pair)).toEqual(
        expect.arrayContaining(['secondary/surface', 'secondary/background']),
      );
    });
  });

  describe('предупреждения', () => {
    it('near-threshold: проходящая пара внутри допуска порога', () => {
      const result = advisor.check(CANON_THEME_FIXTURES[0].seeds);
      const issue = issuesOf(result, 'near-threshold').find((item) => item.pair === 'primary/background');
      expect(issue).toEqual(expect.objectContaining({ severity: 'warning', field: 'primary', required: 4.5 }));
      expect(issue?.actual).toBeGreaterThanOrEqual(4.5);
      expect(issue?.actual).toBeLessThan(4.5 + THEME_EDITOR_CONFIG.warnMarginText);
    });

    it('feedback-text: family проходит индикатор 3:1, но не текст 4.5:1', () => {
      const result = advisor.check({ schemaVersion: 1, mode: 'light', primary: '#111111', surface: '#b8b8b8' });
      const warnings = issuesOf(result, 'feedback-text');
      expect(warnings.map((issue) => issue.pair)).toEqual(
        expect.arrayContaining(['error/surface', 'warning/surface', 'success/surface', 'info/surface']),
      );
      for (const warning of warnings) {
        expect(warning.actual).toBeGreaterThanOrEqual(CONTRAST_THRESHOLDS.largeText);
        expect(warning.actual).toBeLessThan(CONTRAST_THRESHOLDS.text);
      }
    });

    it('mode-mismatch: светлая тема при тёмной поверхности', () => {
      const result = advisor.check({ schemaVersion: 1, mode: 'light', primary: '#ff7ac8', surface: '#201320' });
      expect(issuesOf(result, 'mode-mismatch')).toEqual([
        expect.objectContaining({ severity: 'warning', field: 'mode' }),
      ]);
    });

    it('tint-ignored: тёмная тема и tint слишком близок к surface', () => {
      const result = advisor.check({
        schemaVersion: 1,
        mode: 'dark',
        primary: '#ff7ac8',
        surface: '#201320',
        tint: '#211421',
      });
      expect(issuesOf(result, 'tint-ignored')).toEqual([
        expect.objectContaining({ severity: 'warning', field: 'tint' }),
      ]);
    });

    it('accent-equal: secondary совпадает с primary', () => {
      const result = advisor.check({ ...MINIMAL, secondary: MINIMAL.primary });
      expect(issuesOf(result, 'accent-equal')).toEqual([
        expect.objectContaining({ severity: 'warning', field: 'secondary' }),
      ]);
    });
  });

  it('check не бросает на невалидной форме и не мутирует вход', () => {
    const seeds = { ...CANON_THEME_FIXTURES[0].seeds };
    const snapshot = structuredClone(seeds);
    advisor.check(seeds);
    expect(seeds).toEqual(snapshot);

    const invalid = advisor.check({ schemaVersion: 1, mode: 'light', primary: '#fff', surface: '#fdf2f8' });
    expect(issuesOf(invalid, 'invalid-form')).toHaveLength(1);
    expect(invalid.palette).toBeNull();
  });

  describe('suggest', () => {
    it('детерминирован, не мутирует вход и предлагает компилируемый seed', () => {
      const seeds: ThemeSeeds = { schemaVersion: 1, mode: 'light', primary: '#b0b0b0', surface: '#fafafa' };
      const snapshot = structuredClone(seeds);
      const suggestion = advisor.suggest(seeds);
      expect(suggestion).not.toBeNull();
      expect(advisor.suggest(seeds)).toEqual(suggestion);
      expect(seeds).toEqual(snapshot);
      expect(suggestion?.adjustments).toEqual([{ field: 'primary', from: '#b0b0b0', to: '#6f6f6f' }]);
      expect(suggestion?.seeds.surface).toBe('#fafafa');
      expect(() => compiler.compile(suggestion!.seeds)).not.toThrow();
    });

    it('подстраивает secondary, когда primary уже валиден', () => {
      const seeds: ThemeSeeds = { ...MINIMAL, secondary: '#e8d0e0' };
      const suggestion = advisor.suggest(seeds);
      expect(suggestion?.adjustments).toEqual([
        { field: 'secondary', from: '#e8d0e0', to: suggestion?.seeds.secondary },
      ]);
      expect(() => compiler.compile(suggestion!.seeds)).not.toThrow();
    });

    it('при mode-mismatch предлагает смену режима', () => {
      const seeds: ThemeSeeds = { schemaVersion: 1, mode: 'light', primary: '#ff7ac8', surface: '#201320' };
      const suggestion = advisor.suggest(seeds);
      expect(suggestion?.seeds.mode).toBe('dark');
      expect(suggestion?.adjustments).toEqual([{ field: 'mode', from: 'light', to: 'dark' }]);
    });

    it('возвращает null, если валидный seed не подбирается', () => {
      expect(advisor.suggest({ schemaVersion: 1, mode: 'light', primary: '#1565c0', surface: '#767676' })).toBeNull();
    });

    it('возвращает null, когда ошибок нет', () => {
      expect(advisor.suggest(CANON_THEME_FIXTURES[0].seeds)).toBeNull();
    });
  });
});
