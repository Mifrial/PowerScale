import { inlineHtmlContentService } from '@/modules/Messages/Inline/init';

/**
 * Санитизация HTML-полей карты общим санитайзером Inline/Core UI.
 */
export class CardHtmlService {
  /**
   * Санитизирует HTML.
   *
   * @param html Исходный HTML.
   */
  sanitize(html: string): string {
    return inlineHtmlContentService.sanitize(html);
  }

  /**
   * Проверяет пустоту HTML после санитизации.
   *
   * @param html HTML.
   */
  isEmpty(html: string): boolean {
    return inlineHtmlContentService.isEmpty(html);
  }
}
