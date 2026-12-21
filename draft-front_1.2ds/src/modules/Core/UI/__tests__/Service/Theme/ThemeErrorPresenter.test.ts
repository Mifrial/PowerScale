import { describe, expect, it } from 'vitest';
import { THEME_ERROR_MESSAGES } from '@/modules/Core/UI/Constant/Theme/Error/THEME_ERROR_MESSAGES';
import { ThemeApiError } from '@/modules/Core/UI/Dto/Theme/ThemeApiError';
import { ThemeErrorPresenter } from '@/modules/Core/UI/Service/Theme/ThemeErrorPresenter';

const presenter = new ThemeErrorPresenter();
const GENERIC = 'Не удалось выполнить действие с темой';

describe('ThemeErrorPresenter', () => {
  it('известный код отдаёт русский текст', () => {
    expect(presenter.present(new ThemeApiError('THEME_LIMIT', 'Theme limit is reached'))).toBe(
      THEME_ERROR_MESSAGES.THEME_LIMIT,
    );
  });

  it('неизвестный код отдаёт общий текст', () => {
    expect(presenter.present(new ThemeApiError('UNKNOWN', 'boom'))).toBe(GENERIC);
  });

  it('сетевая или обычная ошибка отдаёт общий текст', () => {
    expect(presenter.present(new Error('Network Error'))).toBe(GENERIC);
    expect(presenter.present('boom')).toBe(GENERIC);
  });

  it('английское сообщение бэкенда не возвращается', () => {
    expect(presenter.present(new ThemeApiError('THEME_DUPLICATE', 'Theme is duplicate'))).not.toBe(
      'Theme is duplicate',
    );
  });
});
