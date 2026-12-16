const UNSUPPORTED_TAGS = new Set([
  'details',
  'summary',
  'aside',
  'div',
  'section',
  'article',
  'figure',
  'figcaption',
  'dl',
  'dt',
  'dd',
  'caption',
  'col',
  'colgroup',
  'tfoot',
]);

/** Определяет разметку, которую визуальный TipTap не сохраняет при редактировании. */
export class RichTextCompatibilityService {
  /**
   * Возвращает список неподдерживаемых тегов/атрибутов в порядке появления.
   *
   * @param html HTML для проверки.
   */
  detect(html: string): string[] {
    if (html.trim() === '') return [];
    const body = new DOMParser().parseFromString(html, 'text/html').body;
    const found: string[] = [];
    const visit = (element: Element): void => {
      const tagName = element.tagName.toLowerCase();
      if (UNSUPPORTED_TAGS.has(tagName)) found.push(tagName);
      if (element.hasAttribute('class')) found.push('class');
      for (const child of Array.from(element.children)) visit(child);
    };
    for (const child of Array.from(body.children)) visit(child);

    return Array.from(new Set(found));
  }

  /** Проверяет, содержит ли HTML неподдерживаемую визуальным редактором разметку. */
  hasUnsupported(html: string): boolean {
    return this.detect(html).length > 0;
  }

  /** Проверяет, потеряет ли переход от исходного HTML к следующему неподдерживаемые признаки. */
  wouldLoseUnsupported(originalHtml: string, nextHtml: string): boolean {
    const original = this.detect(originalHtml);
    if (original.length === 0) return false;
    const next = new Set(this.detect(nextHtml));

    return original.some((token) => !next.has(token));
  }

  /** Убирает неподдерживаемые визуальным редактором теги и class после подтверждения. */
  stripUnsupported(html: string): string {
    if (html.trim() === '') return '';
    const body = new DOMParser().parseFromString(html, 'text/html').body;
    const elements = Array.from(body.querySelectorAll('*'));
    for (const element of elements) element.removeAttribute('class');
    for (const element of elements.reverse()) {
      if (!UNSUPPORTED_TAGS.has(element.tagName.toLowerCase())) continue;
      const parent = element.parentNode;
      if (!parent) continue;
      while (element.firstChild) parent.insertBefore(element.firstChild, element);
      parent.removeChild(element);
    }

    return body.innerHTML;
  }
}
