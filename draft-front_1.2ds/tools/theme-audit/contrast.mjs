/**
 * WCAG 2.x контраст и разбор CSS-цветов: чистые функции без DOM.
 * Формула канона `docs/tr/theme-system.md` §4.1.
 */

const HEX_COLOR = /^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/;
const RGB_FUNCTION = /^rgba?\(([^)]+)\)$/;
const SRGB_THRESHOLD = 0.03928;
const SRGB_DIVISOR = 12.92;
const SRGB_OFFSET = 0.055;
const SRGB_SCALE = 1.055;
const SRGB_EXPONENT = 2.4;
const LUMINANCE_RED = 0.2126;
const LUMINANCE_GREEN = 0.7152;
const LUMINANCE_BLUE = 0.0722;
const CONTRAST_OFFSET = 0.05;
const CHANNEL_MAX = 255;

export function parseHex(value) {
  if (typeof value !== 'string') throw new Error(`Цвет не строка: ${String(value)}`);
  const match = HEX_COLOR.exec(value.trim());
  if (!match) throw new Error(`Невалидный hex-цвет «${value}»: ожидается #rgb или #rrggbb`);
  const digits = match[1].length === 3 ? [...match[1]].map((digit) => digit + digit).join('') : match[1];

  return {
    r: Number.parseInt(digits.slice(0, 2), 16),
    g: Number.parseInt(digits.slice(2, 4), 16),
    b: Number.parseInt(digits.slice(4, 6), 16),
    a: 1,
  };
}

/** Разбирает `rgb(r, g, b)`/`rgba(r, g, b, a)` и hex; мусор отвергает исключением. */
export function parseCssColor(value) {
  if (typeof value !== 'string') throw new Error(`Цвет не строка: ${String(value)}`);
  const trimmed = value.trim();
  if (trimmed.startsWith('#')) return parseHex(trimmed);
  const match = RGB_FUNCTION.exec(trimmed);
  if (!match) throw new Error(`Невалидный CSS-цвет «${value}»`);
  const parts = match[1].split(',').map((part) => part.trim());
  if (parts.length !== 3 && parts.length !== 4) throw new Error(`Ожидается 3 или 4 канала: «${value}»`);
  const channels = parts.slice(0, 3).map((part) => Number(part));
  if (channels.some((channel) => !Number.isFinite(channel) || channel < 0 || channel > CHANNEL_MAX)) {
    throw new Error(`Канал вне 0..255: «${value}»`);
  }
  const alpha = parts.length === 4 ? Number(parts[3]) : 1;
  if (!Number.isFinite(alpha) || alpha < 0 || alpha > 1) throw new Error(`Альфа вне 0..1: «${value}»`);

  return { r: channels[0], g: channels[1], b: channels[2], a: alpha };
}

/** Накладывает полупрозрачный передний цвет на непрозрачный фон. */
export function compositeOver(foreground, background) {
  if (foreground.a === undefined || foreground.a >= 1)
    return { r: foreground.r, g: foreground.g, b: foreground.b, a: 1 };
  const mix = (front, back) => front * foreground.a + back * (1 - foreground.a);

  return {
    r: mix(foreground.r, background.r),
    g: mix(foreground.g, background.g),
    b: mix(foreground.b, background.b),
    a: 1,
  };
}

export function relativeLuminance(color) {
  const linearize = (channel) => {
    const normalized = channel / CHANNEL_MAX;

    return normalized <= SRGB_THRESHOLD
      ? normalized / SRGB_DIVISOR
      : ((normalized + SRGB_OFFSET) / SRGB_SCALE) ** SRGB_EXPONENT;
  };

  return (
    LUMINANCE_RED * linearize(color.r) + LUMINANCE_GREEN * linearize(color.g) + LUMINANCE_BLUE * linearize(color.b)
  );
}

export function contrastRatio(first, second) {
  const firstLuminance = relativeLuminance(typeof first === 'string' ? parseCssColor(first) : first);
  const secondLuminance = relativeLuminance(typeof second === 'string' ? parseCssColor(second) : second);
  const lighter = Math.max(firstLuminance, secondLuminance);
  const darker = Math.min(firstLuminance, secondLuminance);

  return (lighter + CONTRAST_OFFSET) / (darker + CONTRAST_OFFSET);
}

export function roundContrast(value) {
  return Math.round(value * 100) / 100;
}
