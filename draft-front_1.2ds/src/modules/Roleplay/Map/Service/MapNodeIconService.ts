/**
 * Достаёт код символа mdi-иконки из подключённого CSS.
 *
 * Canvas не умеет рисовать CSS-классы, поэтому имя `mdi-city` превращается в
 * символ шрифта через вычисленный `content` псевдоэлемента. Результат кэшируется:
 * перерисовка карты идёт кадр за кадром.
 */
export class MapNodeIconService {
  private readonly glyphs = new Map<string, string | null>();

  /** Символ шрифта для имени иконки; null — иконка неизвестна. */
  getGlyph(icon: string): string | null {
    const name = icon.trim();
    if (name === '') return null;

    const cached = this.glyphs.get(name);
    if (cached !== undefined) return cached;

    const glyph = this.readGlyph(name);
    this.glyphs.set(name, glyph);

    return glyph;
  }

  /** Сбрасывает кэш, например после смены шрифтов. */
  clear(): void {
    this.glyphs.clear();
  }

  private readGlyph(icon: string): string | null {
    if (typeof document === 'undefined') return null;
    const body = document.body;
    if (!body) return null;
    const element = document.createElement('i');
    element.className = `mdi ${icon}`;
    element.style.position = 'absolute';
    element.style.visibility = 'hidden';
    element.setAttribute('aria-hidden', 'true');
    body.appendChild(element);
    const content = getComputedStyle(element, '::before').content;
    element.remove();
    if (content === '' || content === 'none' || content === 'normal') return null;

    const quoted = /^"(.*)"$/.exec(content);
    const glyph = (quoted ? quoted[1] : content).replace(/\\f([0-9a-f]{1,6})/gi, (_match: string, hex: string) =>
      String.fromCodePoint(Number.parseInt(hex, 16)),
    );

    return glyph.trim() === '' ? null : glyph;
  }
}
