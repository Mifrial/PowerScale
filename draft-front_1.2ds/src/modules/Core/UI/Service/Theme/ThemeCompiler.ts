import { CONTRAST_PAIRS } from '@/modules/Core/UI/Constant/Theme/Compiler/CONTRAST_PAIRS';
import { CURRENT_SEED_SCHEMA_VERSION } from '@/modules/Core/UI/Constant/Theme/Schema/CURRENT_SEED_SCHEMA_VERSION';
import { SEED_KEYS } from '@/modules/Core/UI/Constant/Theme/Schema/SEED_KEYS';
import { FEEDBACK_COLORS } from '@/modules/Core/UI/Constant/Theme/Compiler/FEEDBACK_COLORS';
import type { CompiledTheme } from '@/modules/Core/UI/Dto/Theme/CompiledTheme';
import type { ContrastThresholds } from '@/modules/Core/UI/Dto/Theme/ContrastThresholds';
import type { ThemeCompilerConfig } from '@/modules/Core/UI/Dto/Theme/ThemeCompilerConfig';
import type { ThemePalette } from '@/modules/Core/UI/Dto/Theme/ThemePalette';
import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';
import type { ThemeMode } from '@/modules/Core/UI/Enum/Theme/ThemeMode';
import type { ColorMathService } from '@/modules/Core/UI/Service/Theme/ColorMathService';

const MID_LUMINANCE = 0.5;

/**
 * Компилятор seed → полная палитра темы: детерминированная деривация токенов,
 * WCAG-проверки пар и доставка цветов/служебных переменных для Vuetify.
 */
export class ThemeCompiler {
  constructor(
    private readonly colorMath: ColorMathService,
    private readonly config: ThemeCompilerConfig,
    private readonly thresholds: ContrastThresholds,
  ) {}

  compile(seeds: ThemeSeeds): CompiledTheme {
    const normalized = this.normalizeSeeds(seeds);
    const mode = normalized.mode;
    const surface = normalized.surface;
    const primary = normalized.primary;

    const background = this.deriveBackground(normalized);
    const surfaceLightness = this.colorMath.getLightness(surface);
    const surfaceRaised = this.colorMath.shiftLightness(
      surface,
      Math.min(this.config.surfaceRaisedDelta, (1 - surfaceLightness) / 2),
    );
    const surfaceVariant = this.colorMath.mix(surface, primary, this.config.surfaceVariantRatio);
    const surfaceInverse = this.colorMath.shiftLightness(
      surface,
      mode === 'light' ? -this.config.surfaceInverseDelta : this.config.surfaceInverseDelta,
    );
    const secondary =
      normalized.secondary ??
      this.colorMath.mix(
        primary,
        mode === 'light' ? this.config.darkExtreme : this.config.lightExtreme,
        this.config.secondaryMix,
      );

    let onSurface = this.colorMath.pickAccessibleOn(surface, primary, this.thresholds.onSurface, this.config);
    onSurface = this.ensureContrast(onSurface, surfaceRaised, this.thresholds.text, 'on-surface/surface-raised');

    const borders = this.deriveBorders(surface, primary);

    const onPrimary = this.colorMath.pickAccessibleOn(primary, primary, this.thresholds.text, this.config);
    const primaryHover = this.derivePrimaryHover(primary, onPrimary, mode);
    const primaryContainer = this.colorMath.mix(surface, primary, this.config.primaryContainerRatio);
    const onPrimaryContainer = this.colorMath.pickAccessibleOn(
      primaryContainer,
      primary,
      this.thresholds.text,
      this.config,
    );

    const feedback = this.deriveFeedback(surface, mode);

    const onBackground = this.colorMath.pickAccessibleOn(background, primary, this.thresholds.onSurface, this.config);
    const onSurfaceVariant = this.ensureContrast(
      this.colorMath.pickAccessibleOn(surface, primary, this.thresholds.text, this.config),
      surfaceVariant,
      this.thresholds.text,
      'on-surface-variant/surface-variant',
    );
    const onSecondary = this.colorMath.pickAccessibleOn(secondary, secondary, this.thresholds.text, this.config);
    const onSurfaceInverse = this.colorMath.pickAccessibleOn(
      surfaceInverse,
      primary,
      this.thresholds.text,
      this.config,
    );

    const scrollbar = this.deriveScrollbar(surface, primary);
    const focusRing =
      this.colorMath.getContrast(primary, background) >= this.thresholds.borderStrong ? primary : onBackground;
    const scrim = this.config.scrimColor;
    const shadowColor = this.colorMath.mix(this.config.darkExtreme, primary, this.config.shadowPrimaryMix);

    const palette: ThemePalette = {
      background,
      'on-background': onBackground,
      surface,
      'on-surface': onSurface,
      'surface-variant': surfaceVariant,
      'on-surface-variant': onSurfaceVariant,
      'surface-raised': surfaceRaised,
      'surface-inverse': surfaceInverse,
      'on-surface-inverse': onSurfaceInverse,
      border: borders.border,
      'border-strong': borders.borderStrong,
      divider: borders.divider,
      primary,
      'on-primary': onPrimary,
      'primary-hover': primaryHover,
      'primary-container': primaryContainer,
      'on-primary-container': onPrimaryContainer,
      secondary,
      'on-secondary': onSecondary,
      ...feedback,
      scrim,
      scrollbar,
      'focus-ring': focusRing,
      'shadow-color': shadowColor,
    };

    this.assertPaletteContrast(palette);

    const { 'focus-ring': focusRingColor, 'shadow-color': shadowColorValue, ...colors } = palette;

    return {
      dark: mode === 'dark',
      colors,
      variables: {
        'border-color': borders.border,
        'border-opacity': 1,
        'focus-ring-color': focusRingColor,
        'shadow-color': shadowColorValue,
      },
    };
  }

  /**
   * Фон страницы по правилу §5.2 канона: тот же расчёт, что внутри compile,
   * без деривации остальной палитры.
   */
  resolveBackground(seeds: ThemeSeeds): string {
    return this.deriveBackground(seeds);
  }

  private normalizeSeeds(seeds: ThemeSeeds): ThemeSeeds {
    if (!seeds || typeof seeds !== 'object') {
      throw new Error('seed: ожидается объект ThemeSeeds');
    }
    for (const key of Object.keys(seeds)) {
      if (!SEED_KEYS.includes(key)) {
        throw new Error(`seed: лишний ключ «${key}»`);
      }
    }
    if (seeds.schemaVersion !== CURRENT_SEED_SCHEMA_VERSION) {
      throw new Error(
        `schemaVersion: поддерживается только ${CURRENT_SEED_SCHEMA_VERSION}, получено «${String(seeds.schemaVersion)}»`,
      );
    }
    if (seeds.mode !== 'light' && seeds.mode !== 'dark') {
      throw new Error(`mode: неизвестный режим «${String(seeds.mode)}»`);
    }
    const primary = this.requireSeedColor('primary', seeds.primary);
    const surface = this.requireSeedColor('surface', seeds.surface);
    const secondary = this.optionalSeedColor('secondary', seeds.secondary);
    const tint = this.optionalSeedColor('tint', seeds.tint);
    this.assertSurfaceNotExtreme('surface', surface, seeds.mode);
    if (tint) {
      this.assertSurfaceNotExtreme('tint', tint, seeds.mode);
    }

    return { schemaVersion: seeds.schemaVersion, mode: seeds.mode, primary, surface, secondary, tint };
  }

  private requireSeedColor(field: string, value: string | undefined): string {
    if (value === undefined) {
      throw new Error(`${field}: обязательное поле`);
    }

    return this.parseSeedColor(field, value);
  }

  private optionalSeedColor(field: string, value: string | undefined): string | undefined {
    if (value === undefined) {
      return undefined;
    }

    return this.parseSeedColor(field, value);
  }

  private parseSeedColor(field: string, value: string): string {
    if (typeof value !== 'string') {
      throw new Error(`${field}: ожидается строка #RRGGBB`);
    }
    try {
      return this.colorMath.toHex(this.colorMath.parseHex(value));
    } catch {
      throw new Error(`${field}: невалидный hex-цвет «${String(value)}»`);
    }
  }

  private assertSurfaceNotExtreme(field: string, color: string, mode: ThemeMode): void {
    const forbidden = mode === 'light' ? this.config.lightExtreme : this.config.darkExtreme;
    if (color === forbidden) {
      throw new Error(`${field}: чистый крайний цвет ${forbidden} недопустим в ${mode}-теме`);
    }
  }

  private deriveBackground(seeds: ThemeSeeds): string {
    if (seeds.mode === 'light') {
      return seeds.tint ?? seeds.surface;
    }
    if (
      seeds.tint &&
      this.colorMath.getLightness(seeds.surface) - this.colorMath.getLightness(seeds.tint) >= this.config.tintMinGap
    ) {
      return seeds.tint;
    }
    const surfaceLightness = this.colorMath.getLightness(seeds.surface);

    return this.colorMath.shiftLightness(
      seeds.surface,
      -Math.min(this.config.backgroundDerivedGap, surfaceLightness / 2),
    );
  }

  /**
   * Границы структурные — мягкий оттенок primary поверх surface (порог border 1.4:1),
   * интерактивные контуры (border-strong, focus-ring) обязаны держать 3:1.
   * Обе границы идут по одной оси surface → primary, поэтому strong темнее/заметнее border.
   */
  private deriveBorders(surface: string, primary: string): { border: string; borderStrong: string; divider: string } {
    let ratio = this.config.borderMix;
    let border = this.colorMath.mix(surface, primary, ratio);
    while (this.colorMath.getContrast(border, surface) < this.thresholds.border && ratio < 1) {
      ratio = Math.min(1, ratio + this.config.borderStep);
      border = this.colorMath.mix(surface, primary, ratio);
    }
    if (this.colorMath.getContrast(border, surface) < this.thresholds.border) {
      throw new Error(`border/surface: контраст ниже ${this.thresholds.border}`);
    }

    let strongRatio = Math.min(1, ratio + this.config.borderStrongExtra);
    let borderStrong = this.colorMath.mix(surface, primary, strongRatio);
    while (this.colorMath.getContrast(borderStrong, surface) < this.thresholds.borderStrong && strongRatio < 1) {
      strongRatio = Math.min(1, strongRatio + this.config.borderStep);
      borderStrong = this.colorMath.mix(surface, primary, strongRatio);
    }
    if (this.colorMath.getContrast(borderStrong, surface) < this.thresholds.borderStrong) {
      throw new Error(`border-strong/surface: контраст ниже ${this.thresholds.borderStrong}`);
    }

    return {
      border,
      borderStrong,
      divider: this.colorMath.mix(surface, primary, ratio * this.config.dividerRatio),
    };
  }

  private derivePrimaryHover(primary: string, onPrimary: string, mode: ThemeMode): string {
    const direction = mode === 'light' ? -1 : 1;
    let shift = this.config.primaryHoverDelta;
    let hover = this.colorMath.shiftLightness(primary, direction * shift);
    while (this.colorMath.getContrast(onPrimary, hover) < this.thresholds.text && shift > 0) {
      shift = Math.max(0, shift - this.config.primaryHoverStep);
      hover = shift === 0 ? primary : this.colorMath.shiftLightness(primary, direction * shift);
    }
    if (this.colorMath.getContrast(onPrimary, hover) < this.thresholds.text) {
      throw new Error(`on-primary/primary-hover: контраст ниже ${this.thresholds.text}`);
    }

    return hover;
  }

  private deriveScrollbar(surface: string, primary: string): string {
    const primaryContrast = this.colorMath.getContrast(primary, surface);
    let ratio = this.config.scrollbarMix;
    let scrollbar = this.colorMath.mix(surface, primary, ratio);
    while (this.colorMath.getContrast(scrollbar, surface) > primaryContrast && ratio > 0) {
      ratio = Math.max(0, ratio - this.config.scrollbarMixStep);
      scrollbar = this.colorMath.mix(surface, primary, ratio);
    }
    while (this.colorMath.getContrast(scrollbar, surface) < this.thresholds.scrollbar && ratio < 1) {
      ratio = Math.min(1, ratio + this.config.scrollbarMixStep);
      scrollbar = this.colorMath.mix(surface, primary, ratio);
    }
    const contrast = this.colorMath.getContrast(scrollbar, surface);
    if (contrast < this.thresholds.scrollbar || contrast > primaryContrast) {
      throw new Error(
        `scrollbar/surface: контраст ${contrast.toFixed(2)} вне коридора [${this.thresholds.scrollbar}, ${primaryContrast.toFixed(2)}]`,
      );
    }

    return scrollbar;
  }

  private deriveFeedback(
    surface: string,
    mode: ThemeMode,
  ): Pick<
    ThemePalette,
    | 'error'
    | 'on-error'
    | 'error-container'
    | 'on-error-container'
    | 'warning'
    | 'on-warning'
    | 'warning-container'
    | 'on-warning-container'
    | 'success'
    | 'on-success'
    | 'success-container'
    | 'on-success-container'
    | 'info'
    | 'on-info'
    | 'info-container'
    | 'on-info-container'
  > {
    const error = FEEDBACK_COLORS[mode].error;
    const warning = FEEDBACK_COLORS[mode].warning;
    const success = FEEDBACK_COLORS[mode].success;
    const info = FEEDBACK_COLORS[mode].info;
    const errorContainer = this.colorMath.mix(surface, error, this.config.feedbackContainerRatio);
    const warningContainer = this.colorMath.mix(surface, warning, this.config.feedbackContainerRatio);
    const successContainer = this.colorMath.mix(surface, success, this.config.feedbackContainerRatio);
    const infoContainer = this.colorMath.mix(surface, info, this.config.feedbackContainerRatio);

    return {
      error,
      'on-error': this.colorMath.pickAccessibleOn(error, error, this.thresholds.text, this.config),
      'error-container': errorContainer,
      'on-error-container': this.colorMath.pickAccessibleOn(errorContainer, error, this.thresholds.text, this.config),
      warning,
      'on-warning': this.colorMath.pickAccessibleOn(warning, warning, this.thresholds.text, this.config),
      'warning-container': warningContainer,
      'on-warning-container': this.colorMath.pickAccessibleOn(
        warningContainer,
        warning,
        this.thresholds.text,
        this.config,
      ),
      success,
      'on-success': this.colorMath.pickAccessibleOn(success, success, this.thresholds.text, this.config),
      'success-container': successContainer,
      'on-success-container': this.colorMath.pickAccessibleOn(
        successContainer,
        success,
        this.thresholds.text,
        this.config,
      ),
      info,
      'on-info': this.colorMath.pickAccessibleOn(info, info, this.thresholds.text, this.config),
      'info-container': infoContainer,
      'on-info-container': this.colorMath.pickAccessibleOn(infoContainer, info, this.thresholds.text, this.config),
    };
  }

  private ensureContrast(color: string, target: string, minContrast: number, label: string): string {
    let result = color;
    for (let shift = 0; this.colorMath.getContrast(result, target) < minContrast; shift += 1) {
      if (shift >= this.config.onMaxShifts) {
        throw new Error(`Не удалось подобрать ${label}: контраст ниже ${minContrast}`);
      }
      const extreme =
        this.colorMath.getRelativeLuminance(target) < MID_LUMINANCE
          ? this.config.lightExtreme
          : this.config.darkExtreme;
      result = this.colorMath.mix(result, extreme, this.config.onShiftStep);
    }

    return result;
  }

  private assertPaletteContrast(palette: ThemePalette): void {
    for (const [foreground, background, minimum] of CONTRAST_PAIRS) {
      const actual = this.colorMath.getContrast(palette[foreground], palette[background]);
      if (actual < minimum) {
        throw new Error(`Контраст ${foreground}/${background} = ${actual.toFixed(2)} ниже ${minimum}`);
      }
    }

    const borderContrast = this.colorMath.getContrast(palette.border, palette.surface);
    const dividerContrast = this.colorMath.getContrast(palette.divider, palette.surface);
    if (dividerContrast >= borderContrast) {
      throw new Error(
        `divider должен быть слабее border: ${dividerContrast.toFixed(2)} >= ${borderContrast.toFixed(2)}`,
      );
    }
  }
}
