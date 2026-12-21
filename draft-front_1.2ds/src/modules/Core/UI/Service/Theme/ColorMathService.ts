import type { Hsl } from '@/modules/Core/UI/Dto/Theme/Hsl';
import type { Rgb } from '@/modules/Core/UI/Dto/Theme/Rgb';
import type { ThemeCompilerConfig } from '@/modules/Core/UI/Dto/Theme/ThemeCompilerConfig';

const HEX_COLOR = /^#[0-9a-fA-F]{6}$/;
const CHANNEL_MAX = 255;
const HUE_FULL_TURN = 360;
const HUE_SEGMENT = 60;
const NEUTRAL_SATURATION = 0;
const MID_LIGHTNESS = 0.5;
const HUE_THIRD = 1 / 3;
const HUE_HALF = 1 / 2;
const HUE_TWO_THIRDS = 2 / 3;
const HUE_SIXTH = 1 / 6;
const SRGB_THRESHOLD = 0.03928;
const SRGB_DIVISOR = 12.92;
const SRGB_OFFSET = 0.055;
const SRGB_SCALE = 1.055;
const SRGB_EXPONENT = 2.4;
const LUMINANCE_RED = 0.2126;
const LUMINANCE_GREEN = 0.7152;
const LUMINANCE_BLUE = 0.0722;
const CONTRAST_OFFSET = 0.05;

/**
 * Детерминированная цветовая арифметика движка тем: hex, sRGB-смеси,
 * HSL-сдвиги светлоты и WCAG 2.x контраст.
 */
export class ColorMathService {
  parseHex(hex: string): Rgb {
    if (!HEX_COLOR.test(hex)) {
      throw new Error(`Невалидный hex-цвет «${hex}»: ожидается #RRGGBB`);
    }

    return {
      r: Number.parseInt(hex.slice(1, 3), 16),
      g: Number.parseInt(hex.slice(3, 5), 16),
      b: Number.parseInt(hex.slice(5, 7), 16),
    };
  }

  toHex(rgb: Rgb): string {
    const channel = (value: number): string =>
      Math.round(this.clamp(value, 0, CHANNEL_MAX))
        .toString(16)
        .padStart(2, '0');

    return `#${channel(rgb.r)}${channel(rgb.g)}${channel(rgb.b)}`;
  }

  mix(from: string, to: string, ratio: number): string {
    const first = this.parseHex(from);
    const second = this.parseHex(to);
    const interpolate = (left: number, right: number): number => left * (1 - ratio) + right * ratio;

    return this.toHex({
      r: interpolate(first.r, second.r),
      g: interpolate(first.g, second.g),
      b: interpolate(first.b, second.b),
    });
  }

  shiftLightness(color: string, delta: number): string {
    const hsl = this.toHsl(this.parseHex(color));

    return this.toHex(this.fromHsl({ ...hsl, l: this.clamp(hsl.l + delta, 0, 1) }));
  }

  getLightness(color: string): number {
    return this.toHsl(this.parseHex(color)).l;
  }

  getRelativeLuminance(color: string): number {
    const rgb = this.parseHex(color);
    const linearize = (channel: number): number => {
      const normalized = channel / CHANNEL_MAX;

      return normalized <= SRGB_THRESHOLD
        ? normalized / SRGB_DIVISOR
        : ((normalized + SRGB_OFFSET) / SRGB_SCALE) ** SRGB_EXPONENT;
    };

    return LUMINANCE_RED * linearize(rgb.r) + LUMINANCE_GREEN * linearize(rgb.g) + LUMINANCE_BLUE * linearize(rgb.b);
  }

  getContrast(first: string, second: string): number {
    const firstLuminance = this.getRelativeLuminance(first);
    const secondLuminance = this.getRelativeLuminance(second);
    const lighter = Math.max(firstLuminance, secondLuminance);
    const darker = Math.min(firstLuminance, secondLuminance);

    return (lighter + CONTRAST_OFFSET) / (darker + CONTRAST_OFFSET);
  }

  pickAccessibleOn(surface: string, hue: string, minContrast: number, config: ThemeCompilerConfig): string {
    const lightCandidate = this.mix(config.lightExtreme, hue, config.onTintRatio);
    const darkCandidate = this.mix(config.darkExtreme, hue, config.onTintRatio);
    const lightWins = this.getContrast(lightCandidate, surface) >= this.getContrast(darkCandidate, surface);
    let candidate = lightWins ? lightCandidate : darkCandidate;

    for (let shift = 0; this.getContrast(candidate, surface) < minContrast; shift += 1) {
      if (shift >= config.onMaxShifts) {
        throw new Error(`Не удалось подобрать on-цвет для поверхности ${surface}: контраст ниже ${minContrast}`);
      }
      candidate = this.mix(candidate, this.nearestExtreme(candidate, config), config.onShiftStep);
    }

    return candidate;
  }

  private nearestExtreme(color: string, config: ThemeCompilerConfig): string {
    const lightness = this.getRelativeLuminance(color);
    const toLight = Math.abs(lightness - this.getRelativeLuminance(config.lightExtreme));
    const toDark = Math.abs(lightness - this.getRelativeLuminance(config.darkExtreme));

    return toLight <= toDark ? config.lightExtreme : config.darkExtreme;
  }

  private toHsl(rgb: Rgb): Hsl {
    const r = rgb.r / CHANNEL_MAX;
    const g = rgb.g / CHANNEL_MAX;
    const b = rgb.b / CHANNEL_MAX;
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const l = (max + min) / 2;
    if (max === min) {
      return { h: 0, s: NEUTRAL_SATURATION, l };
    }
    const delta = max - min;
    const s = l > MID_LIGHTNESS ? delta / (2 - max - min) : delta / (max + min);
    let h: number;
    if (max === r) {
      h = (g - b) / delta + (g < b ? 6 : 0);
    } else if (max === g) {
      h = (b - r) / delta + 2;
    } else {
      h = (r - g) / delta + 4;
    }

    return { h: h * HUE_SEGMENT, s, l };
  }

  private fromHsl(hsl: Hsl): Rgb {
    const h = (((hsl.h % HUE_FULL_TURN) + HUE_FULL_TURN) % HUE_FULL_TURN) / HUE_FULL_TURN;
    if (hsl.s === 0) {
      const value = hsl.l * CHANNEL_MAX;

      return { r: value, g: value, b: value };
    }
    const q = hsl.l < MID_LIGHTNESS ? hsl.l * (1 + hsl.s) : hsl.l + hsl.s - hsl.l * hsl.s;
    const p = 2 * hsl.l - q;

    return {
      r: this.hueToChannel(p, q, h + HUE_THIRD) * CHANNEL_MAX,
      g: this.hueToChannel(p, q, h) * CHANNEL_MAX,
      b: this.hueToChannel(p, q, h - HUE_THIRD) * CHANNEL_MAX,
    };
  }

  private hueToChannel(p: number, q: number, t: number): number {
    let normalized = t;
    if (normalized < 0) normalized += 1;
    if (normalized > 1) normalized -= 1;
    if (normalized < HUE_SIXTH) return p + (q - p) * 6 * normalized;
    if (normalized < HUE_HALF) return q;
    if (normalized < HUE_TWO_THIRDS) return p + (q - p) * (HUE_TWO_THIRDS - normalized) * 6;

    return p;
  }

  private clamp(value: number, min: number, max: number): number {
    return Math.min(max, Math.max(min, value));
  }
}
