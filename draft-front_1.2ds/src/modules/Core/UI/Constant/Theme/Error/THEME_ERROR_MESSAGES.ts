/** Русские тексты ошибок действий с темами по коду конверта бэкенда. */
export const THEME_ERROR_MESSAGES: Readonly<Record<string, string>> = {
  AUTH_REQUIRED: 'Нужно войти в аккаунт',
  INVALID_PARAMS: 'Некорректные параметры запроса',
  THEME_INVALID: 'Недопустимые данные темы',
  THEME_DUPLICATE: 'Тема с таким названием уже есть',
  THEME_NOT_FOUND: 'Тема не найдена',
  THEME_LIMIT: 'Достигнут лимит в 20 тем',
  THEME_CONFLICT: 'Не удалось сохранить изменения, попробуйте ещё раз',
  CSRF: 'Сессия устарела, обновите страницу',
  INTERNAL: 'Внутренняя ошибка сервера',
};
