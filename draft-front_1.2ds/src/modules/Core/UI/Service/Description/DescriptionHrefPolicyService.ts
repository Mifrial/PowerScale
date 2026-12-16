import { DESCRIPTION_SAFE_HREF_REGEXP } from '@/modules/Core/UI/Constant/Description/DESCRIPTION_SAFE_HREF_REGEXP';

/** Единая проверка схем и относительных путей ссылок для HTML-санитайзера и редакторов. */
export class DescriptionHrefPolicyService {
  private readonly pattern = new RegExp(DESCRIPTION_SAFE_HREF_REGEXP, 'i');

  /**
   * Проверяет href после удаления пробелов и управляющих символов.
   *
   * @param href Значение ссылки.
   */
  isSafeHref(href: string): boolean {
    let normalized = '';
    for (const char of href) {
      const code = char.codePointAt(0) ?? 0;
      if (code <= 0x20 || code === 0x7f || /\s/.test(char)) continue;
      normalized += char;
    }

    return normalized !== '' && this.pattern.test(normalized);
  }
}
