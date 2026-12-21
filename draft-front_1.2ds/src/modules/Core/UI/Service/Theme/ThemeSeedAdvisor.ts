import { CONTRAST_PAIRS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_PAIRS';
import { THEME_COMPILER_CONFIG } from '@/modules/Core/UI/Constant/Theme/Compiler/THEME_COMPILER_CONFIG';
import type { CompiledTheme } from '@/modules/Core/UI/Dto/Theme/CompiledTheme';
import type { ContrastThresholds } from '@/modules/Core/UI/Dto/Theme/ContrastThresholds';
import type { ThemeEditorConfig } from '@/modules/Core/UI/Dto/Theme/ThemeEditorConfig';
import type { ThemePalette } from '@/modules/Core/UI/Dto/Theme/ThemePalette';
import type { ThemeSeedCheck } from '@/modules/Core/UI/Dto/Theme/ThemeSeedCheck';
import type { ThemeSeedIssue } from '@/modules/Core/UI/Dto/Theme/ThemeSeedIssue';
import type { ThemeSeedSuggestion } from '@/modules/Core/UI/Dto/Theme/ThemeSeedSuggestion';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { SeedField } from '@/modules/Core/UI/Enum/Theme/SeedField';
import type { SemanticToken } from '@/modules/Core/UI/Enum/Theme/SemanticToken';
import type { ThemeMode } from '@/modules/Core/UI/Enum/Theme/ThemeMode';
import type { ThemeSeedIssueCode } from '@/modules/Core/UI/Enum/Theme/ThemeSeedIssueCode';
import type { ColorMathService } from '@/modules/Core/UI/Service/Theme/ColorMathService';
import type { ThemeCompiler } from '@/modules/Core/UI/Service/Theme/ThemeCompiler';
import type { ThemeSeedsValidator } from '@/modules/Core/UI/Service/Theme/ThemeSeedsValidator';

const FEEDBACK_FAMILIES = ['error', 'warning', 'success', 'info'] as const;

/**
 * Анализ seed для редактора темы: строгая санитизация, контрастная диагностика
 * с точными числами и детерминированный подбор исправления.
 */
export class ThemeSeedAdvisor {
  constructor(
    private readonly colorMath: ColorMathService,
    private readonly compiler: ThemeCompiler,
    private readonly seedsValidator: ThemeSeedsValidator,
    private readonly thresholds: ContrastThresholds,
    private readonly config: ThemeEditorConfig,
  ) {}

  /** Возвращает seed канонической формы с hex в нижнем регистре или бросает ThemeApiError. */
  sanitize(value: unknown): ThemeSeeds {
    const validated = this.seedsValidator.validate(value);

    return {
      schemaVersion: validated.schemaVersion,
      mode: validated.mode,
      primary: this.normalizeColor(validated.primary),
      surface: this.normalizeColor(validated.surface),
      ...(validated.secondary === undefined ? {} : { secondary: this.normalizeColor(validated.secondary) }),
      ...(validated.tint === undefined ? {} : { tint: this.normalizeColor(validated.tint) }),
    };
  }

  /** Диагностика уже канонического по форме seed; не бросает на пользовательских данных. */
  check(seeds: ThemeSeeds): ThemeSeedCheck {
    let canonical: ThemeSeeds;
    try {
      canonical = this.sanitize(seeds);
    } catch (error) {
      return {
        seeds,
        compiled: null,
        palette: null,
        issues: [this.issue('invalid-form', 'error', null, this.errorMessage(error))],
      };
    }

    const issues: ThemeSeedIssue[] = [];
    const background = this.compiler.resolveBackground(canonical);
    this.checkSurface(canonical, issues);
    this.checkDirectPairs(canonical, background, issues);

    let compiled: CompiledTheme | null = null;
    try {
      compiled = this.compiler.compile(canonical);
    } catch (error) {
      issues.push(this.issue('contrast', 'error', null, `Компилятор: ${this.errorMessage(error)}`));
    }
    const palette = compiled === null ? null : this.buildPalette(compiled);
    if (palette !== null) {
      this.collectPaletteWarnings(palette, issues);
    }
    this.collectSeedWarnings(canonical, issues);

    return { seeds: canonical, compiled, palette, issues };
  }

  /** Детерминированный подбор исправления; null — подобрать не удалось. */
  suggest(seeds: ThemeSeeds): ThemeSeedSuggestion | null {
    let canonical: ThemeSeeds;
    try {
      canonical = this.sanitize(seeds);
    } catch {
      return null;
    }
    const issues = this.check(canonical).issues;
    if (!issues.some((issue) => issue.severity === 'error')) {
      return null;
    }
    const modeSuggestion = this.suggestMode(canonical, issues);
    if (modeSuggestion !== null) {
      return modeSuggestion;
    }
    for (const field of ['primary', 'secondary'] as const) {
      const suggestion = this.suggestAccent(canonical, field);
      if (suggestion !== null) {
        return suggestion;
      }
    }

    return null;
  }

  private suggestMode(seeds: ThemeSeeds, issues: readonly ThemeSeedIssue[]): ThemeSeedSuggestion | null {
    if (!issues.some((issue) => issue.code === 'mode-mismatch')) {
      return null;
    }
    const to: ThemeMode = seeds.mode === 'light' ? 'dark' : 'light';
    const candidate: ThemeSeeds = { ...seeds, mode: to };
    if (this.tryCompile(candidate) === null) {
      return null;
    }

    return { seeds: candidate, adjustments: [{ field: 'mode', from: seeds.mode, to }] };
  }

  private suggestAccent(seeds: ThemeSeeds, field: SeedField): ThemeSeedSuggestion | null {
    const original = seeds[field];
    if (original === undefined) {
      return null;
    }
    const background = this.compiler.resolveBackground(seeds);
    let current = original;
    for (let step = 0; step < this.config.adjustMaxSteps; step += 1) {
      const next = this.shiftToRaiseContrast(current, seeds.surface, background, seeds.mode);
      if (next === current) {
        return null;
      }
      current = next;
      const candidate: ThemeSeeds = { ...seeds, [field]: current };
      if (this.tryCompile(candidate) !== null) {
        return { seeds: candidate, adjustments: [{ field, from: original, to: current }] };
      }
    }

    return null;
  }

  /**
   * Сдвиг светлоты на шаг конфига в сторону, увеличивающую минимум контраста
   * акцента к surface и background; при равенстве — в сторону, типичную для режима.
   */
  private shiftToRaiseContrast(color: string, surface: string, background: string, mode: ThemeMode): string {
    const score = (candidate: string): number =>
      Math.min(this.colorMath.getContrast(candidate, surface), this.colorMath.getContrast(candidate, background));
    const currentScore = score(color);
    const lighter = this.colorMath.shiftLightness(color, this.config.adjustStep);
    const darker = this.colorMath.shiftLightness(color, -this.config.adjustStep);
    const lighterScore = score(lighter);
    const darkerScore = score(darker);
    if (Math.max(lighterScore, darkerScore) <= currentScore) {
      return color;
    }
    if (lighterScore === darkerScore) {
      return mode === 'light' ? darker : lighter;
    }

    return lighterScore > darkerScore ? lighter : darker;
  }

  private checkSurface(seeds: ThemeSeeds, issues: ThemeSeedIssue[]): void {
    const forbidden = seeds.mode === 'light' ? THEME_COMPILER_CONFIG.lightExtreme : THEME_COMPILER_CONFIG.darkExtreme;
    if (seeds.surface === forbidden) {
      issues.push(
        this.issue(
          'surface-extreme',
          'error',
          'surface',
          `Поверхность не может быть чистым ${forbidden} в ${seeds.mode}-теме`,
        ),
      );
    }
    if (seeds.tint === forbidden) {
      issues.push(
        this.issue(
          'surface-extreme',
          'error',
          'tint',
          `Оттенок фона не может быть чистым ${forbidden} в ${seeds.mode}-теме`,
        ),
      );
    }
    if (this.bestPossibleContrast(seeds.surface) < this.thresholds.onSurface) {
      issues.push(
        this.issue(
          'surface-mid',
          'error',
          'surface',
          `Поверхность слишком средняя: даже чёрный и белый не дают ${this.thresholds.onSurface}:1`,
        ),
      );
    }
  }

  private checkDirectPairs(seeds: ThemeSeeds, background: string, issues: ThemeSeedIssue[]): void {
    const targetColors = { surface: seeds.surface, background };
    const pairs: readonly (readonly [SeedField, keyof typeof targetColors])[] = [
      ['primary', 'surface'],
      ['primary', 'background'],
      ['secondary', 'surface'],
      ['secondary', 'background'],
    ];
    for (const [field, target] of pairs) {
      const color = seeds[field];
      if (color === undefined) {
        continue;
      }
      const actual = this.colorMath.getContrast(color, targetColors[target]);
      const required = this.thresholds.text;
      if (actual < required) {
        issues.push({
          code: 'contrast',
          severity: 'error',
          field,
          message: `${field}/${target}: ${actual.toFixed(2)} < ${required}`,
          pair: `${field}/${target}`,
          actual,
          required,
        });
      }
    }
  }

  private collectPaletteWarnings(palette: ThemePalette, issues: ThemeSeedIssue[]): void {
    for (const [foreground, background, required] of CONTRAST_PAIRS) {
      const actual = this.colorMath.getContrast(palette[foreground], palette[background]);
      const margin = required >= this.thresholds.text ? this.config.warnMarginText : this.config.warnMarginLargeText;
      if (actual >= required && actual < required + margin) {
        issues.push({
          code: 'near-threshold',
          severity: 'warning',
          field: this.fieldForToken(foreground),
          message: `Близко к порогу ${foreground}/${background}: ${actual.toFixed(2)} при минимуме ${required}`,
          pair: `${foreground}/${background}`,
          actual,
          required,
        });
      }
    }
    for (const family of FEEDBACK_FAMILIES) {
      const actual = this.colorMath.getContrast(palette[family], palette.surface);
      if (actual < this.thresholds.text) {
        issues.push({
          code: 'feedback-text',
          severity: 'warning',
          field: null,
          message: `Как текст ${family}/surface: ${actual.toFixed(2)} < ${this.thresholds.text}`,
          pair: `${family}/surface`,
          actual,
          required: this.thresholds.text,
        });
      }
    }
  }

  private collectSeedWarnings(seeds: ThemeSeeds, issues: ThemeSeedIssue[]): void {
    const surfaceLightness = this.colorMath.getLightness(seeds.surface);
    if (seeds.mode === 'light' && surfaceLightness < this.config.lightModeMinLightness) {
      issues.push(
        this.issue(
          'mode-mismatch',
          'warning',
          'mode',
          `Светлая тема при светлоте поверхности ${surfaceLightness.toFixed(2)} < ${this.config.lightModeMinLightness}`,
        ),
      );
    }
    if (seeds.mode === 'dark' && surfaceLightness > this.config.darkModeMaxLightness) {
      issues.push(
        this.issue(
          'mode-mismatch',
          'warning',
          'mode',
          `Тёмная тема при светлоте поверхности ${surfaceLightness.toFixed(2)} > ${this.config.darkModeMaxLightness}`,
        ),
      );
    }
    if (seeds.mode === 'dark' && seeds.tint !== undefined && this.compiler.resolveBackground(seeds) !== seeds.tint) {
      issues.push(
        this.issue(
          'tint-ignored',
          'warning',
          'tint',
          'Оттенок фона слишком близок к поверхности: фон выведется автоматически',
        ),
      );
    }
    if (seeds.secondary !== undefined && seeds.secondary === seeds.primary) {
      issues.push(this.issue('accent-equal', 'warning', 'secondary', 'Дополнительный цвет совпадает с основным'));
    }
  }

  private tryCompile(seeds: ThemeSeeds): CompiledTheme | null {
    try {
      return this.compiler.compile(seeds);
    } catch {
      return null;
    }
  }

  private buildPalette(compiled: CompiledTheme): ThemePalette {
    return {
      ...compiled.colors,
      'focus-ring': compiled.variables['focus-ring-color'],
      'shadow-color': compiled.variables['shadow-color'],
    };
  }

  /** Максимум контраста любого on-цвета к данному цвету: лучший из крайних тонов компилятора. */
  private bestPossibleContrast(color: string): number {
    return Math.max(
      this.colorMath.getContrast(color, THEME_COMPILER_CONFIG.lightExtreme),
      this.colorMath.getContrast(color, THEME_COMPILER_CONFIG.darkExtreme),
    );
  }

  private fieldForToken(token: SemanticToken): SeedField | null {
    return token === 'primary' || token === 'secondary' ? token : null;
  }

  private normalizeColor(color: string): string {
    return this.colorMath.toHex(this.colorMath.parseHex(color));
  }

  private issue(
    code: ThemeSeedIssueCode,
    severity: ThemeSeedIssue['severity'],
    field: SeedField | null,
    message: string,
  ): ThemeSeedIssue {
    return { code, severity, field, message };
  }

  private errorMessage(error: unknown): string {
    return error instanceof Error ? error.message : String(error);
  }
}
