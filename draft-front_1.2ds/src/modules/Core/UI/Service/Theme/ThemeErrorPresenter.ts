import { THEME_ERROR_MESSAGES } from '@/modules/Core/UI/Constant/Theme/Error/THEME_ERROR_MESSAGES';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';

const GENERIC_MESSAGE = 'Не удалось выполнить действие с темой';

/**
 * Переводит ошибку темы в русский текст: технические сообщения бэкенда
 * наружу не отдаются.
 */
export class ThemeErrorPresenter {
  present(error: unknown): string {
    if (error instanceof ThemeApiError) {
      return THEME_ERROR_MESSAGES[error.code] ?? GENERIC_MESSAGE;
    }

    return GENERIC_MESSAGE;
  }
}
