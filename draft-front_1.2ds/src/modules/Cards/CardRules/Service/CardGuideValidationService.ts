import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { inlineHtmlContentService } from '@/modules/Messages/Inline/init';
import { CardGuideLimits } from '@/modules/Cards/CardRules/Constant/CardGuideLimits';

/** Валидация и санитизация полей раздела справочника правил. */
export class CardGuideValidationService {
  /**
   * Проверяет заголовок раздела.
   *
   * @param title Заголовок.
   */
  validateTitle(title: string): string | null {
    const trimmed = title.trim();
    if (trimmed === '' || trimmed.length > CardGuideLimits.titleMax) {
      return `Заголовок обязателен и не длиннее ${CardGuideLimits.titleMax} символов`;
    }

    return null;
  }

  /**
   * Валидирует и очищает форму раздела.
   *
   * @param title Заголовок.
   * @param html HTML-текст.
   */
  validateSection(
    title: string,
    html: string,
  ): {
    payload: { title: string; html: string } | null;
    errors: Record<string, string>;
  } {
    const errors: Record<string, string> = {};
    const titleError = this.validateTitle(title);
    if (titleError !== null) errors.title = titleError;

    let cleanedHtml = '';
    if (html.length > CardGuideLimits.htmlMax) {
      errors.html = 'HTML раздела слишком длинный';
    } else {
      cleanedHtml = inlineHtmlContentService.sanitize(html);
      if (cleanedHtml.length > CardGuideLimits.htmlMax) errors.html = 'HTML раздела слишком длинный';
      else if (inlineHtmlContentService.isEmpty(cleanedHtml)) errors.html = 'Текст раздела обязателен';
    }

    if (Object.keys(errors).length > 0) return { payload: null, errors };

    return {
      payload: { title: title.trim(), html: cleanedHtml },
      errors,
    };
  }

  /**
   * Преобразует серверную ошибку в ошибки полей формы.
   *
   * @param caught Исключение транспорта.
   */
  mapServerError(caught: unknown): Record<string, string> {
    if (!(caught instanceof ActionFailure)) {
      return { form: caught instanceof Error ? caught.message : 'Не удалось сохранить раздел' };
    }

    const details = caught.details;
    const field =
      details !== null &&
      details !== undefined &&
      typeof details === 'object' &&
      'field' in details &&
      typeof details.field === 'string'
        ? details.field
        : '';
    if (field === 'title' || field === 'html' || field === 'ids') return { [field]: caught.message };

    return { form: caught.message };
  }
}
