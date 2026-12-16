import { descriptionHtmlSanitizerService } from '@/modules/Core/UI/Service/Instance/descriptionHtmlSanitizerService';

/** Приводит значение заметки к HTML и прогоняет через общий санитайзер. */
export class InlineHtmlContentService {
  normalize(value: string): string {
    if (/<[a-z][\s\S]*>/i.test(value)) return value;

    return value
      .split('\n')
      .map((paragraph) => `<p>${this.escapeHtml(paragraph)}</p>`)
      .join('');
  }

  sanitize(value: string): string {
    return descriptionHtmlSanitizerService.sanitize(this.normalize(value));
  }

  /** Проверяет отсутствие значимого текста после очистки. */
  isEmpty(value: string): boolean {
    const clean = this.sanitize(value);
    const body = new DOMParser().parseFromString(clean, 'text/html').body;
    const text = (body.textContent ?? '').replace(/[\s\u00a0\u200b\ufeff]+/g, '');

    return text === '';
  }

  private escapeHtml(value: string): string {
    return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }
}
